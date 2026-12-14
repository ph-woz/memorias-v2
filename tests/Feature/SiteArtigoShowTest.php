<?php

namespace Tests\Feature;

use App\Enums\StatusArtigo;
use App\Models\Artigo;
use App\Models\ArtigoDocumento;
use App\Models\PalavraChave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteArtigoShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_pagina_do_artigo_renderiza_documentos_como_botoes(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('artigos/documentos/completo.pdf', '%PDF-1.4');

        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Artigo com anexos',
            'slug' => 'aaaa',
            'doi' => '10.1590/0074-02760190230',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        ArtigoDocumento::factory()->for($artigo)->comArquivo('artigos/documentos/completo.pdf')->create([
            'titulo' => 'PDF completo',
            'ordem' => 0,
        ]);

        ArtigoDocumento::factory()->for($artigo)->create([
            'titulo' => 'HTML',
            'arquivo' => null,
            'url' => 'https://exemplo.com/artigo.html',
            'ordem' => 1,
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('Artigo com anexos')
            ->assertSeeText('10.1590/0074-02760190230')
            ->assertSeeText('PDF')
            ->assertSeeText('HTML')
            ->assertSee('artigos/documentos/completo.pdf', false)
            ->assertSee('https://exemplo.com/artigo.html', false);
    }

    public function test_pagina_do_artigo_vincula_citacoes_ao_painel_de_referencias(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Artigo com citações',
            'slug' => 'citacoes',
            'conteudo' => '<p>Resultado importante<sup>(1, 2)</sup> no estudo de 416 km<sup>2 </sup>estimados.</p>',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $artigo->sincronizarReferencias([
            'Primeira referência completa.',
            'Segunda referência completa.',
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('class="citacao-ref"', false)
            ->assertSee('data-refs="1,2"', false)
            ->assertSee('416 km<sup>2 </sup>estimados', false)
            ->assertSee('artigoReferencias', false)
            ->assertSeeText('Primeira referência completa.')
            ->assertSeeText('Segunda referência completa.');
    }

    public function test_pagina_do_artigo_nao_duplica_numeracao_das_referencias(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Artigo com refs numeradas',
            'slug' => 'refs-numeradas',
            'conteudo' => '<p>Texto.</p>',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        // Simula dado legado já gravado com número no texto.
        $artigo->referencias()->create([
            'texto' => '71. Dale C, Almeida CE. Title of the paper. 2019.',
            'ordem' => 0,
        ]);

        $html = $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('Dale C, Almeida CE. Title of the paper. 2019.')
            ->assertDontSeeText('71. 71')
            ->assertDontSeeText('71. Dale')
            ->getContent();

        $this->assertStringContainsString('list-decimal', $html);
        $this->assertStringNotContainsString('>71. Dale', $html);
    }

    public function test_pagina_do_artigo_exibe_key_words_apos_o_resumo(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Artigo com key words',
            'slug' => 'com-key-words',
            'resumo' => '<p><strong>BACKGROUND</strong> Texto do abstract.</p>',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $artigo->sincronizarPalavrasChave([
            'flavivirus',
            'cerebrospinal fluid',
            'dengue virus',
        ]);

        $html = $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('Key words')
            ->assertSeeText('flavivirus - cerebrospinal fluid - dengue virus')
            ->getContent();

        $posResumo = strpos($html, 'BACKGROUND');
        $posKeywords = strpos($html, 'Key words');
        $posCorpo = strpos($html, 'conteudo-rico prose prose-xl');

        $this->assertNotFalse($posResumo);
        $this->assertNotFalse($posKeywords);
        $this->assertNotFalse($posCorpo);
        $this->assertTrue($posResumo < $posKeywords);
        $this->assertTrue($posKeywords < $posCorpo);
    }

    public function test_pagina_do_artigo_exibe_titulo_referencias_igual_ao_pdf(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'English article with REFERENCES heading',
            'slug' => 'refs-heading-pdf',
            'conteudo' => '<h2><strong>ACKNOWLEDGEMENTS</strong></h2><p>Thanks.</p>'
                .'<h2><strong>AUTHORS\' CONTRIBUTION</strong></h2><p>JC wrote.</p>',
            'titulo_referencias' => 'REFERENCES',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $artigo->sincronizarReferencias([
            'Lent H, Wygodzinsky P. Revision of the Triatominae. 1979.',
        ]);

        $this->withSession(['locale' => 'pt_BR'])
            ->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('REFERENCES')
            ->assertDontSeeText('Referências');
    }

    public function test_pagina_do_artigo_infere_references_pelo_conteudo_ingles(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Legacy english article',
            'slug' => 'refs-infer-en',
            'conteudo' => '<h2><strong>ACKNOWLEDGEMENTS</strong></h2><p>Thanks to the referees.</p>',
            'titulo_referencias' => null,
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $artigo->sincronizarReferencias(['Stanaway JD. The burden of Chagas disease. 2015.']);

        $this->withSession(['locale' => 'pt_BR'])
            ->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('REFERENCES')
            ->assertDontSeeText('Referências');
    }

    public function test_pagina_do_artigo_exibe_accepted_articles(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->aceito()->publicado()->create([
            'titulo' => 'Artigo aceito',
            'slug' => 'artigo-aceito',
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeText('Accepted Articles')
            ->assertSeeText('Yes');
    }

    public function test_pagina_do_artigo_renderiza_titulo_com_html(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->publicado()->create([
            'titulo' => '<p>Título com <em>ênfase</em></p>',
            'slug' => 'titulo-com-enfase',
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('Título com <em>ênfase</em>', false)
            ->assertSeeText('Título com ênfase');
    }

    public function test_pagina_do_artigo_mostra_palavras_chave_na_ordem_inclusive_as_da_lixeira(): void
    {
        $artigo = Artigo::factory()->for(User::factory(), 'cadastrante')->create([
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);
        $lixeira = PalavraChave::factory()->create(['nome' => 'signaling pathway']);
        $lixeira->delete();
        $artigo->palavrasChave()->attach([
            PalavraChave::factory()->create(['nome' => 'snail'])->id => ['ordem' => 2],
            $lixeira->id => ['ordem' => 1],
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSeeInOrder(['signaling pathway', 'snail']);
    }

    public function test_titulo_nao_exibe_quebra_de_linha_gravada_como_no_legado(): void
    {
        $artigo = Artigo::factory()->for(User::factory(), 'cadastrante')->create([
            'titulo' => '<p>Peroxisome proliferator-activated<br />receptor gamma</p>',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('proliferator-activatedreceptor gamma', false);
    }

    public function test_conteudo_troca_barra_vertical_como_no_legado(): void
    {
        $artigo = Artigo::factory()->for(User::factory(), 'cadastrante')->create([
            'conteudo' => '<p>ACCEPT SUBMISSION | RECEIVED 16 OCTOBER 2024</p>',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('ACCEPT SUBMISSION  |RECEIVED 16 OCTOBER 2024', false);
    }
}

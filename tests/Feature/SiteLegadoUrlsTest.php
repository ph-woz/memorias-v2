<?php

namespace Tests\Feature;

use App\Enums\StatusArtigo;
use App\Models\Artigo;
use App\Models\ArtigoDocumento;
use App\Models\ArtigoReferencia;
use App\Models\Categoria;
use App\Models\PalavraChave;
use App\Models\TipoArtigo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteLegadoUrlsTest extends TestCase
{
    use RefreshDatabase;

    private function artigoPublicado(array $atributos = []): Artigo
    {
        return Artigo::factory()->for(User::factory(), 'cadastrante')->create(array_merge([
            'titulo' => 'Artigo migrado',
            'slug' => 'artigo-migrado-11085',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ], $atributos));
    }

    public function test_url_de_artigo_do_legado_redireciona_para_url_nova(): void
    {
        $artigo = $this->artigoPublicado();

        $this->get('/article/'.$artigo->id.'/0063-first-isolation')
            ->assertRedirect(route('site.artigos.show', $artigo))
            ->assertStatus(301);
    }

    public function test_url_de_artigo_em_rascunho_do_legado_retorna_404(): void
    {
        $artigo = $this->artigoPublicado(['status' => StatusArtigo::Rascunho, 'publicado_em' => null]);

        $this->get('/article/'.$artigo->id.'/qualquer')->assertNotFound();
    }

    public function test_download_do_legado_usa_id_do_arquivo_e_nome_original(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('legado/arquivos/abc123.pdf', '%PDF-1.4 conteudo');

        $artigo = $this->artigoPublicado();
        $documento = ArtigoDocumento::factory()->for($artigo)->comArquivo('legado/arquivos/abc123.pdf')->create([
            'titulo' => 'PDF',
            'nome_original' => '25_0063.pdf',
        ]);

        $this->get('/article/'.$documento->id.'?task=artigo.download')
            ->assertOk()
            ->assertDownload('25_0063.pdf');

        $this->get('/content/new-articles/'.$documento->id.'?task=artigo.download')
            ->assertOk()
            ->assertDownload('25_0063.pdf');

        $this->get(route('site.artigos.show', $artigo))
            ->assertSee('/article/'.$documento->id.'?task=artigo.download', false);
    }

    public function test_pagina_reproduz_cabecalho_paginas_keywords_e_links_de_referencia_do_legado(): void
    {
        $tipo = TipoArtigo::factory()->create(['nome' => 'Full paper', 'nome_artigo' => 'Original Article']);
        $artigo = $this->artigoPublicado(['tipo_artigo_id' => $tipo->id, 'paginas' => '259-268']);
        $artigo->categorias()->attach(Categoria::factory()->create(['nome' => 'VOLUME 120 | 2025']));

        $palavra = PalavraChave::query()->create(['nome' => 'M. brisbanense', 'nome_html' => '<p><em>M. brisbanense</em></p>']);
        $artigo->palavrasChave()->attach($palavra, ['ordem' => 1]);

        ArtigoReferencia::query()->create([
            'artigo_id' => $artigo->id,
            'texto' => '<p>Autor A. <em>Trypanosoma cruzi</em> study. 2013.</p>',
            'links' => [['texto' => 'PubMed', 'url' => 'https://www.ncbi.nlm.nih.gov/pubmed/24210256']],
            'ordem' => 1,
        ]);

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('Mem Inst Oswaldo Cruz, Rio de Janeiro, VOLUME 120 | 2025', false)
            ->assertSeeText('Original Article')
            ->assertSeeText('259-268')
            ->assertSee('<em>M. brisbanense</em>', false)
            ->assertSee('<em>Trypanosoma cruzi</em>', false)
            ->assertSee('href="https://www.ncbi.nlm.nih.gov/pubmed/24210256"', false);
    }

    public function test_pagina_numera_citacoes_autor_ano_como_o_legado(): void
    {
        $artigo = $this->artigoPublicado([
            'resumo' => '<p>Abstract cites (WHO 2017).</p>',
            'conteudo' => '<p>Cases registered annually (WHO 2017). Severe (MS 2016). Labelled with α<sup>3</sup>P-dATP.</p>',
        ]);

        // Ordem do legado com salto (1, 3): o número exibido é a ordem, como no Joomla.
        foreach ([1 => 'MS 2016', 3 => 'WHO 2017'] as $ordem => $rotulo) {
            ArtigoReferencia::query()->create([
                'artigo_id' => $artigo->id,
                'texto' => $rotulo.' reference text.',
                'rotulo_citacao' => $rotulo,
                'ordem' => $ordem,
            ]);
        }

        $this->get(route('site.artigos.show', $artigo))
            ->assertOk()
            ->assertSee('(<em>WHO 2017 <button type="button" class="citacao-ref" data-refs="3"', false)
            ->assertSee('<li id="referencia-3" value="3">', false)
            ->assertSee('Abstract cites (<em>WHO 2017 <button', false)
            ->assertSee('α<sup>3</sup>P-dATP', false)
            ->assertSee('(<em>MS 2016 <button type="button" class="citacao-ref" data-refs="1"', false);
    }

    public function test_urls_de_volume_e_suplemento_do_legado_redirecionam_para_a_categoria(): void
    {
        $categoria = Categoria::factory()->create(['nome' => 'VOLUME 120 | 2025']);

        foreach (['/content/past-issues/past/', '/content/supplements/supplement/', '/content/past/'] as $prefixo) {
            $this->get($prefixo.$categoria->id)
                ->assertStatus(301)
                ->assertRedirect(route('site.categorias.show', $categoria));
        }

        $this->get('/content/past-issues/past/999999')->assertNotFound();
        $this->get('/content/new-articles/'.$categoria->id)->assertNotFound();
    }
}

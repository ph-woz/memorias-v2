<?php

namespace Tests\Feature;

use App\Enums\StatusArtigo;
use App\Models\AreaTematica;
use App\Models\Artigo;
use App\Models\Categoria;
use App\Models\TipoArtigo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteBuscaTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_exibe_formulario_de_busca(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('name="q"', false)
            ->assertSee(route('site.busca', absolute: false), false);
    }

    public function test_busca_vazia_lista_todos_os_publicados(): void
    {
        $usuario = User::factory()->create();
        Artigo::factory()->for($usuario, 'cadastrante')->create(['titulo' => 'Artigo antigo', 'status' => StatusArtigo::Publicado, 'publicado_em' => now()->subDays(3)]);
        Artigo::factory()->for($usuario, 'cadastrante')->create(['titulo' => 'Artigo novo', 'status' => StatusArtigo::Publicado, 'publicado_em' => now()->subDay()]);
        Artigo::factory()->for($usuario, 'cadastrante')->create(['titulo' => 'Artigo em rascunho', 'status' => StatusArtigo::Rascunho, 'publicado_em' => null]);

        $this->get(route('site.busca', ['q' => '']))
            ->assertOk()
            ->assertSeeText('2 artigos')
            ->assertSeeInOrder(['Artigo novo', 'Artigo antigo'])
            ->assertDontSeeText('Artigo em rascunho')
            ->assertSee('name="volume"', false)
            ->assertSee('name="tipo"', false)
            ->assertSee('name="area"', false);

        $this->get(route('site.busca', ['ordem' => 'antigos']))
            ->assertSeeInOrder(['Artigo antigo', 'Artigo novo']);
    }

    public function test_filtros_de_volume_tipo_e_area_combinam_com_a_busca(): void
    {
        $usuario = User::factory()->create();
        $volume = Categoria::factory()->create(['nome' => 'Vol. 120 | 2025', 'slug' => 'vol-120']);
        $numero = Categoria::factory()->subcategoria($volume)->create(['nome' => '120(1) 2025', 'slug' => '120-1']);
        $outroVolume = Categoria::factory()->create(['nome' => 'Vol. 119 | 2024', 'slug' => 'vol-119']);
        $tipo = TipoArtigo::factory()->create(['nome' => 'Short Communication']);
        $area = AreaTematica::factory()->create(['nome' => 'Dengue', 'slug' => 'dengue']);

        $publicado = ['status' => StatusArtigo::Publicado, 'publicado_em' => now()->subDay()];
        $alvo = Artigo::factory()->for($usuario, 'cadastrante')->create(['titulo' => 'Vetores no número 1', 'tipo_artigo_id' => $tipo->id] + $publicado);
        $alvo->categorias()->attach($numero);
        $alvo->areasTematicas()->attach($area);
        $outro = Artigo::factory()->for($usuario, 'cadastrante')->create(['titulo' => 'Vetores do ano anterior'] + $publicado);
        $outro->categorias()->attach($outroVolume);

        $this->get(route('site.busca', ['volume' => $volume->id]))
            ->assertOk()
            ->assertSeeText('Vetores no número 1')
            ->assertDontSeeText('Vetores do ano anterior')
            ->assertSeeText('Limpar filtros');

        $this->get(route('site.busca', ['q' => 'vetores', 'tipo' => $tipo->id]))
            ->assertSeeText('1 resultado para')
            ->assertSeeText('Vetores no número 1')
            ->assertDontSeeText('Vetores do ano anterior');

        $this->get(route('site.busca', ['area' => $area->id, 'volume' => $outroVolume->id]))
            ->assertSeeText('Nenhum artigo encontrado com esses filtros.');
    }

    public function test_busca_retorna_artigos_publicados_correspondentes(): void
    {
        $usuario = User::factory()->create();

        Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Vetores da dengue no IOC',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
            'resumo' => 'Estudo de campo.',
            'artigos_aceitos' => true,
        ]);

        Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'História da microbiologia',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDays(2),
            'resumo' => 'Outro tema.',
        ]);

        Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Vetores em rascunho',
            'status' => StatusArtigo::Rascunho,
            'publicado_em' => null,
        ]);

        $this->get(route('site.busca', ['q' => 'vetores']))
            ->assertOk()
            ->assertSeeText('Vetores da dengue no IOC')
            ->assertSeeText('Accepted Articles')
            ->assertSeeText('Yes')
            ->assertDontSeeText('História da microbiologia')
            ->assertDontSeeText('Vetores em rascunho');
    }

    public function test_busca_por_autor_encontra_artigo_publicado(): void
    {
        $usuario = User::factory()->create();

        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Artigo com autor especial',
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subDay(),
        ]);

        $artigo->sincronizarAutores(['Maria da Silva Cruz']);

        $this->get(route('site.busca', ['q' => 'Maria da Silva']))
            ->assertOk()
            ->assertSeeText('Artigo com autor especial');
    }

    public function test_usuario_autenticado_encontra_rascunhos_na_busca(): void
    {
        $usuario = User::factory()->create();

        Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Extracellular vesicles in draft search',
            'status' => StatusArtigo::Rascunho,
            'publicado_em' => null,
        ]);

        $this->actingAs($usuario)
            ->get(route('site.busca', ['q' => 'Extracellular']))
            ->assertOk()
            ->assertSeeText('Extracellular vesicles in draft search')
            ->assertSeeText('Rascunho')
            ->assertSeeText('incluindo rascunhos');
    }

    public function test_visitante_nao_encontra_rascunhos_na_busca(): void
    {
        $usuario = User::factory()->create();

        Artigo::factory()->for($usuario, 'cadastrante')->create([
            'titulo' => 'Extracellular vesicles in draft search',
            'status' => StatusArtigo::Rascunho,
            'publicado_em' => null,
        ]);

        $this->get(route('site.busca', ['q' => 'Extracellular']))
            ->assertOk()
            ->assertDontSeeText('Extracellular vesicles in draft search')
            ->assertSeeText('Nenhum artigo encontrado');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Artigo;
use App\Models\Categoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CategoriaCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_autenticado_pode_listar_categorias(): void
    {
        $usuario = User::factory()->create();
        Categoria::factory()->count(2)->create();

        $this->actingAs($usuario)
            ->get(route('categorias.index'))
            ->assertOk()
            ->assertSee(__('Nova categoria'));
    }

    public function test_usuario_autenticado_pode_criar_categoria_com_foto_e_seo(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create();
        $foto = UploadedFile::fake()->image('memorias.jpg');

        $response = $this->actingAs($usuario)->post(route('categorias.store'), [
            'nome' => 'Histórias de Família',
            'slug' => 'historias-de-familia',
            'foto' => $foto,
            'seo_titulo' => 'Histórias de família para guardar',
            'seo_descricao' => 'Relatos e fotos que atravessam gerações.',
            'seo_palavras_chave' => 'família, histórias, memórias',
        ]);

        $categoria = Categoria::query()->firstOrFail();

        $response->assertRedirect(route('categorias.edit', $categoria));
        $this->assertDatabaseHas('categorias', [
            'id' => $categoria->id,
            'nome' => 'Histórias de Família',
            'slug' => 'historias-de-familia',
            'seo_titulo' => 'Histórias de família para guardar',
            'seo_descricao' => 'Relatos e fotos que atravessam gerações.',
            'seo_palavras_chave' => 'família, histórias, memórias',
        ]);
        $this->assertNotNull($categoria->foto);
        $this->assertStringEndsWith('.webp', $categoria->foto);
        Storage::disk('public')->assertExists($categoria->foto);
        $this->assertSame('image/webp', Storage::disk('public')->mimeType($categoria->foto));
    }

    public function test_usuario_pode_criar_categoria_sem_foto(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->post(route('categorias.store'), [
            'nome' => 'Sem Foto',
            'slug' => 'sem-foto',
        ]);

        $categoria = Categoria::query()->where('slug', 'sem-foto')->firstOrFail();

        $response->assertRedirect(route('categorias.edit', $categoria));
        $this->assertNull($categoria->foto);
    }

    public function test_usuario_pode_criar_categoria_com_conteudo(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->post(route('categorias.store'), [
            'nome' => 'Com Conteúdo',
            'slug' => 'com-conteudo',
            'conteudo' => '<p>Texto rico da categoria</p>',
        ]);

        $categoria = Categoria::query()->where('slug', 'com-conteudo')->firstOrFail();

        $response->assertRedirect(route('categorias.edit', $categoria));
        $this->assertDatabaseHas('categorias', [
            'id' => $categoria->id,
            'conteudo' => '<p>Texto rico da categoria</p>',
        ]);
    }

    public function test_formulario_de_categoria_exibe_editor_de_conteudo(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->get(route('categorias.create'))
            ->assertOk()
            ->assertSee(__('Conteúdo'))
            ->assertSee('editor-conteudo', false)
            ->assertSee('urlUploadConteudoImagem', false)
            ->assertSee('categorias\/conteudo\/imagens', false);
    }

    public function test_usuario_pode_enviar_imagem_do_conteudo_da_categoria(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create();
        $imagem = UploadedFile::fake()->image('figura.jpg', 800, 600);

        $response = $this->actingAs($usuario)
            ->postJson(route('categorias.conteudo.imagens.store'), [
                'imagem' => $imagem,
            ]);

        $response->assertOk()
            ->assertJsonStructure(['url']);

        $url = $response->json('url');
        $this->assertIsString($url);
        $this->assertStringContainsString('/storage/categorias/conteudo/', $url);

        $arquivos = Storage::disk('public')->allFiles('categorias/conteudo');
        $this->assertCount(1, $arquivos);
        $this->assertStringEndsWith('.webp', $arquivos[0]);
    }

    public function test_envio_de_imagem_do_conteudo_da_categoria_exige_arquivo_valido(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->postJson(route('categorias.conteudo.imagens.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('imagem');
    }

    public function test_slug_duplicado_recebe_erro_de_validacao(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create();
        Categoria::factory()->create([
            'nome' => 'Memórias',
            'slug' => 'memorias',
        ]);

        $this->actingAs($usuario)->post(route('categorias.store'), [
            'nome' => 'Outro nome',
            'slug' => 'memorias',
            'foto' => UploadedFile::fake()->image('memorias.jpg'),
        ])->assertSessionHasErrors('slug');
    }

    public function test_nome_duplicado_recebe_erro_de_validacao(): void
    {
        $usuario = User::factory()->create();
        Categoria::factory()->create([
            'nome' => 'Memórias',
            'slug' => 'memorias',
        ]);

        $this->actingAs($usuario)->post(route('categorias.store'), [
            'nome' => 'Memórias',
            'slug' => 'memorias-2',
        ])->assertSessionHasErrors('nome');
    }

    public function test_usuario_pode_atualizar_categoria(): void
    {
        Storage::fake('public');

        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create([
            'nome' => 'Antiga',
            'slug' => 'antiga',
            'seo_titulo' => 'Antigo título',
        ]);

        $this->actingAs($usuario)
            ->put(route('categorias.update', $categoria), [
                'nome' => 'Nova',
                'slug' => 'nova',
                'conteudo' => '<p>Conteúdo atualizado</p>',
                'seo_titulo' => 'Novo título SEO',
                'seo_descricao' => 'Nova descrição SEO.',
                'seo_palavras_chave' => 'nova, categoria',
            ])
            ->assertRedirect(route('categorias.edit', $categoria));

        $this->assertDatabaseHas('categorias', [
            'id' => $categoria->id,
            'nome' => 'Nova',
            'slug' => 'nova',
            'conteudo' => '<p>Conteúdo atualizado</p>',
            'seo_titulo' => 'Novo título SEO',
            'seo_descricao' => 'Nova descrição SEO.',
            'seo_palavras_chave' => 'nova, categoria',
        ]);
    }

    public function test_edicao_mostra_ver_no_site(): void
    {
        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create([
            'nome' => 'Reviews',
            'slug' => 'reviews',
        ]);

        $this->actingAs($usuario)
            ->get(route('categorias.edit', $categoria))
            ->assertOk()
            ->assertSee('Ver no site')
            ->assertSee('value="ver_no_site"', false)
            ->assertSee('form="formulario-categoria"', false)
            ->assertSee("window.open('about:blank', 'memorias_ver_no_site')", false);
    }

    public function test_ver_no_site_salva_categoria_antes_de_abrir(): void
    {
        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create([
            'nome' => 'Antiga',
            'slug' => 'antiga',
        ]);

        $resposta = $this->actingAs($usuario)
            ->put(route('categorias.update', $categoria), [
                'nome' => 'Reviews',
                'slug' => 'reviews',
                'acao' => 'ver_no_site',
            ]);

        $categoriaAtualizada = $categoria->fresh();

        $resposta
            ->assertRedirect(route('categorias.edit', $categoriaAtualizada))
            ->assertSessionHas('status', 'categoria-atualizada')
            ->assertSessionHas(
                'abrir_site_url',
                route('site.categorias.show', $categoriaAtualizada),
            );

        $this->followRedirects($resposta)
            ->assertOk()
            ->assertSee('memorias_ver_no_site', false)
            ->assertSee('abrir-site-fallback', false)
            ->assertSee('reviews', false);
    }

    public function test_usuario_pode_excluir_categoria(): void
    {
        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create();
        $artigo = Artigo::factory()->for($usuario, 'cadastrante')->create();
        $artigo->categorias()->attach($categoria);

        $this->actingAs($usuario)
            ->delete(route('categorias.destroy', $categoria))
            ->assertRedirect(route('categorias.index'));

        $this->assertSoftDeleted($categoria);
        $this->assertDatabaseHas('artigo_categoria', [
            'artigo_id' => $artigo->id,
            'categoria_id' => $categoria->id,
        ]);
    }

    public function test_usuario_pode_listar_e_restaurar_categoria_excluida(): void
    {
        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create(['nome' => 'Arquivada']);
        $categoria->delete();

        $this->actingAs($usuario)
            ->get(route('categorias.index', ['status' => 'excluidos']))
            ->assertOk()
            ->assertSee('Arquivada');

        $this->actingAs($usuario)
            ->post(route('categorias.restore', $categoria))
            ->assertRedirect(route('categorias.index', ['status' => 'excluidos']));

        $this->assertNotSoftDeleted($categoria);
    }

    public function test_usuario_pode_buscar_categorias(): void
    {
        $usuario = User::factory()->create();
        Categoria::factory()->create(['nome' => 'Viagens', 'slug' => 'viagens']);
        Categoria::factory()->create(['nome' => 'Receitas', 'slug' => 'receitas']);

        $this->actingAs($usuario)
            ->get(route('categorias.index', ['q' => 'Viagens']))
            ->assertOk()
            ->assertSee('Viagens')
            ->assertDontSee('Receitas');
    }

    public function test_edicao_de_categoria_raiz_permite_criar_subcategoria(): void
    {
        $usuario = User::factory()->create();
        $categoria = Categoria::factory()->create([
            'nome' => 'Histórias',
            'slug' => 'historias',
        ]);

        $this->actingAs($usuario)
            ->get(route('categorias.edit', $categoria))
            ->assertOk()
            ->assertSee(__('Subcategorias'))
            ->assertSee(__('Nova subcategoria'))
            ->assertSee(route('categorias.create', ['parent' => $categoria->id], false), false);
    }

    public function test_usuario_pode_criar_subcategoria(): void
    {
        $usuario = User::factory()->create();
        $pai = Categoria::factory()->create([
            'nome' => 'Histórias',
            'slug' => 'historias',
        ]);

        $response = $this->actingAs($usuario)->post(route('categorias.store'), [
            'parent_id' => $pai->id,
            'nome' => 'Infância',
            'slug' => 'infancia',
        ]);

        $subcategoria = Categoria::query()->where('slug', 'infancia')->firstOrFail();

        $response->assertRedirect(route('categorias.edit', $subcategoria));
        $this->assertDatabaseHas('categorias', [
            'id' => $subcategoria->id,
            'parent_id' => $pai->id,
            'nome' => 'Infância',
            'slug' => 'infancia',
        ]);

        $this->actingAs($usuario)
            ->get(route('categorias.edit', $pai))
            ->assertOk()
            ->assertSee('Infância')
            ->assertSee('infancia');
    }

    public function test_nao_permite_criar_subcategoria_de_outra_subcategoria(): void
    {
        $usuario = User::factory()->create();
        $pai = Categoria::factory()->create(['nome' => 'Pai', 'slug' => 'pai']);
        $filho = Categoria::factory()->subcategoria($pai)->create([
            'nome' => 'Filho',
            'slug' => 'filho',
        ]);

        $this->actingAs($usuario)
            ->post(route('categorias.store'), [
                'parent_id' => $filho->id,
                'nome' => 'Neto',
                'slug' => 'neto',
            ])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_index_lista_apenas_categorias_raiz_por_padrao(): void
    {
        $usuario = User::factory()->create();
        $pai = Categoria::factory()->create(['nome' => 'Categoria Raiz', 'slug' => 'categoria-raiz']);
        Categoria::factory()->subcategoria($pai)->create([
            'nome' => 'Sub Escondida',
            'slug' => 'sub-escondida',
        ]);

        $this->actingAs($usuario)
            ->get(route('categorias.index'))
            ->assertOk()
            ->assertSee('Categoria Raiz')
            ->assertDontSee('Sub Escondida');
    }

    public function test_excluir_categoria_raiz_exclui_subcategorias(): void
    {
        $usuario = User::factory()->create();
        $pai = Categoria::factory()->create(['nome' => 'Raiz', 'slug' => 'raiz']);
        $filho = Categoria::factory()->subcategoria($pai)->create([
            'nome' => 'Filho Soft',
            'slug' => 'filho-soft',
        ]);

        $this->actingAs($usuario)
            ->delete(route('categorias.destroy', $pai))
            ->assertRedirect(route('categorias.index'));

        $this->assertSoftDeleted($pai);
        $this->assertSoftDeleted($filho);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Artigo;
use App\Models\Categoria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoriaSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_pode_abrir_categoria_no_site(): void
    {
        $categoria = Categoria::factory()->create([
            'nome' => 'Memórias',
            'slug' => 'memorias',
        ]);

        $publicado = Artigo::factory()->publicado()->create([
            'titulo' => 'Artigo da categoria',
        ]);
        $publicado->categorias()->sync([$categoria->id]);

        $rascunho = Artigo::factory()->create([
            'titulo' => 'Rascunho oculto',
        ]);
        $rascunho->categorias()->sync([$categoria->id]);

        $this->get(route('site.categorias.show', $categoria))
            ->assertOk()
            ->assertSee('Memórias')
            ->assertSee('Artigo da categoria')
            ->assertDontSee('Rascunho oculto');
    }

    public function test_pagina_da_categoria_lista_subcategorias(): void
    {
        $pai = Categoria::factory()->create([
            'nome' => 'Ciências',
            'slug' => 'ciencias',
        ]);
        $filho = Categoria::factory()->subcategoria($pai)->create([
            'nome' => 'Biologia',
            'slug' => 'biologia',
        ]);

        $this->get(route('site.categorias.show', $pai))
            ->assertOk()
            ->assertSee('Biologia')
            ->assertSee(route('site.categorias.show', $filho, false), false);

        $this->get(route('site.categorias.show', $filho))
            ->assertOk()
            ->assertSee('Ciências')
            ->assertSeeText('Subcategoria');
    }

    public function test_pagina_da_categoria_exibe_conteudo_rico(): void
    {
        $categoria = Categoria::factory()->create([
            'nome' => 'Arquivo',
            'slug' => 'arquivo',
            'conteudo' => '<p>História da categoria no site</p>',
        ]);

        $this->get(route('site.categorias.show', $categoria))
            ->assertOk()
            ->assertSee('História da categoria no site', false)
            ->assertSee('conteudo-rico', false);
    }
}

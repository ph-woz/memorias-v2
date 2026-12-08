<?php

namespace Tests\Feature;

use App\Models\TipoArtigo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TipoArtigoCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_autenticado_pode_listar_tipos_de_artigos(): void
    {
        $usuario = User::factory()->create();
        TipoArtigo::factory()->count(2)->create();

        $this->actingAs($usuario)
            ->get(route('tipos_artigos.index'))
            ->assertOk()
            ->assertSee(__('Novo tipo de artigo'));
    }

    public function test_usuario_pode_filtrar_tipos_de_artigos_por_status(): void
    {
        $usuario = User::factory()->create();
        TipoArtigo::factory()->create(['nome' => 'Tipo ligado', 'ativo' => true]);
        TipoArtigo::factory()->inativo()->create(['nome' => 'Tipo desligado']);

        $this->actingAs($usuario)
            ->get(route('tipos_artigos.index', ['status' => 'ativos']))
            ->assertOk()
            ->assertSee('Tipo ligado')
            ->assertDontSee('Tipo desligado');

        $this->actingAs($usuario)
            ->get(route('tipos_artigos.index', ['status' => 'desativados']))
            ->assertOk()
            ->assertSee('Tipo desligado')
            ->assertDontSee('Tipo ligado');
    }

    public function test_usuario_autenticado_pode_criar_tipo_de_artigo(): void
    {
        $usuario = User::factory()->create();

        $response = $this->actingAs($usuario)->post(route('tipos_artigos.store'), [
            'nome' => 'Ensaio',
            'ativo' => true,
        ]);

        $tipoArtigo = TipoArtigo::query()->firstOrFail();

        $response->assertRedirect(route('tipos_artigos.edit', $tipoArtigo));
        $this->assertDatabaseHas('tipos_artigos', [
            'id' => $tipoArtigo->id,
            'nome' => 'Ensaio',
            'ativo' => 1,
        ]);
    }

    public function test_usuario_pode_atualizar_tipo_de_artigo(): void
    {
        $usuario = User::factory()->create();
        $tipoArtigo = TipoArtigo::factory()->create([
            'nome' => 'Antigo',
            'ativo' => true,
        ]);

        $this->actingAs($usuario)
            ->put(route('tipos_artigos.update', $tipoArtigo), [
                'nome' => 'Novo',
                'ativo' => false,
            ])
            ->assertRedirect(route('tipos_artigos.edit', $tipoArtigo));

        $this->assertDatabaseHas('tipos_artigos', [
            'id' => $tipoArtigo->id,
            'nome' => 'Novo',
            'ativo' => 0,
        ]);
    }

    public function test_usuario_pode_excluir_tipo_de_artigo(): void
    {
        $usuario = User::factory()->create();
        $tipoArtigo = TipoArtigo::factory()->create();

        $this->actingAs($usuario)
            ->delete(route('tipos_artigos.destroy', $tipoArtigo))
            ->assertRedirect(route('tipos_artigos.index'));

        $this->assertSoftDeleted($tipoArtigo);
    }

    public function test_usuario_pode_restaurar_tipo_de_artigo(): void
    {
        $usuario = User::factory()->create();
        $tipoArtigo = TipoArtigo::factory()->create(['nome' => 'Restaurável']);
        $tipoArtigo->delete();

        $this->actingAs($usuario)
            ->post(route('tipos_artigos.restore', $tipoArtigo))
            ->assertRedirect(route('tipos_artigos.index', ['status' => 'excluidos']));

        $this->assertNotSoftDeleted($tipoArtigo);
    }

    public function test_usuario_pode_buscar_tipos_de_artigos(): void
    {
        $usuario = User::factory()->create();
        TipoArtigo::factory()->create(['nome' => 'Resenha']);
        TipoArtigo::factory()->create(['nome' => 'Crônica']);

        $this->actingAs($usuario)
            ->get(route('tipos_artigos.index', ['q' => 'Resenha']))
            ->assertOk()
            ->assertSee('Resenha')
            ->assertDontSee('Crônica');
    }

    public function test_criar_tipo_de_artigo_sem_nome_recebe_erro_de_validacao(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->post(route('tipos_artigos.store'), [
                'nome' => '',
                'ativo' => true,
            ])
            ->assertSessionHasErrors('nome');
    }
}

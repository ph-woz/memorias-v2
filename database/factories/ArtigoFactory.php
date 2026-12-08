<?php

namespace Database\Factories;

use App\Enums\StatusArtigo;
use App\Models\Artigo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Artigo>
 */
class ArtigoFactory extends Factory
{
    protected $model = Artigo::class;

    public function definition(): array
    {
        $titulo = fake()->sentence(6);

        return [
            'cadastrante_id' => User::factory(),
            'titulo' => $titulo,
            'slug' => Str::slug($titulo).'-'.fake()->unique()->numerify('###'),
            'resumo' => fake()->optional()->sentence(12),
            'conteudo' => fake()->paragraphs(3, true),
            'status' => StatusArtigo::Rascunho,
            'artigos_aceitos' => false,
            'publicado_em' => null,
        ];
    }

    public function aceito(): static
    {
        return $this->state(fn (): array => [
            'artigos_aceitos' => true,
        ]);
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Artigo $artigo): void {
            if ($artigo->autores()->exists() || filled($artigo->autores_html)) {
                return;
            }

            $artigo->sincronizarAutores([
                $artigo->cadastrante?->nome ?? fake('pt_BR')->name(),
            ]);
        });
    }

    public function publicado(): static
    {
        return $this->state(fn (): array => [
            'status' => StatusArtigo::Publicado,
            'publicado_em' => now()->subHour(),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Models\TipoArtigo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TipoArtigo>
 */
class TipoArtigoFactory extends Factory
{
    protected $model = TipoArtigo::class;

    public function definition(): array
    {
        return [
            'nome' => Str::title(fake()->unique()->words(2, true)),
            'ativo' => true,
        ];
    }

    public function inativo(): static
    {
        return $this->state(fn (): array => [
            'ativo' => false,
        ]);
    }
}

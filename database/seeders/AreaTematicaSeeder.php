<?php

namespace Database\Seeders;

use App\Models\AreaTematica;
use Database\Seeders\Concerns\CarregaTaxonomiasAdmin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AreaTematicaSeeder extends Seeder
{
    use CarregaTaxonomiasAdmin;

    public function run(): void
    {
        $nomes = $this->taxonomiasDoAdmin()['areas_tematicas'];
        $slugs = [];

        foreach ($nomes as $nome) {
            $slug = Str::slug($nome);
            $slugs[] = $slug;

            AreaTematica::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'nome' => $nome,
                    'deleted_at' => null,
                ],
            );
        }

        AreaTematica::query()
            ->whereNotIn('slug', $slugs)
            ->get()
            ->each(fn (AreaTematica $area) => $area->delete());
    }
}

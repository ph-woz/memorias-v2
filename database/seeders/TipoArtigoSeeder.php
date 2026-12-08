<?php

namespace Database\Seeders;

use App\Models\TipoArtigo;
use Database\Seeders\Concerns\CarregaTaxonomiasAdmin;
use Illuminate\Database\Seeder;

class TipoArtigoSeeder extends Seeder
{
    use CarregaTaxonomiasAdmin;

    public function run(): void
    {
        $nomes = $this->taxonomiasDoAdmin()['tipos_artigos'];

        foreach ($nomes as $nome) {
            TipoArtigo::withTrashed()->updateOrCreate(
                ['nome' => $nome],
                [
                    'ativo' => true,
                    'deleted_at' => null,
                ],
            );
        }

        TipoArtigo::query()
            ->whereNotIn('nome', $nomes)
            ->get()
            ->each(fn (TipoArtigo $tipo) => $tipo->delete());
    }
}

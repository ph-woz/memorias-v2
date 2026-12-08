<?php

namespace Database\Seeders;

use App\Models\PalavraChave;
use Database\Seeders\Concerns\CarregaTaxonomiasAdmin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PalavraChaveSeeder extends Seeder
{
    use CarregaTaxonomiasAdmin;

    public function run(): void
    {
        $nomes = $this->taxonomiasDoAdmin()['palavras_chave'];
        $agora = now();
        $nomesLower = [];

        foreach (array_chunk($nomes, 500) as $lote) {
            foreach ($lote as $nome) {
                $nomesLower[mb_strtolower($nome)] = $nome;
            }

            $existentes = PalavraChave::withTrashed()
                ->whereIn('nome', $lote)
                ->get(['id', 'nome', 'deleted_at']);

            $porNome = $existentes->keyBy(fn (PalavraChave $item): string => mb_strtolower($item->nome));

            $novos = [];

            foreach ($lote as $nome) {
                $chave = mb_strtolower($nome);
                $existente = $porNome->get($chave);

                if ($existente === null) {
                    $novos[] = [
                        'nome' => $nome,
                        'created_at' => $agora,
                        'updated_at' => $agora,
                    ];

                    continue;
                }

                if ($existente->trashed() || $existente->nome !== $nome) {
                    $existente->restore();
                    $existente->forceFill([
                        'nome' => $nome,
                        'deleted_at' => null,
                    ])->save();
                }
            }

            if ($novos !== []) {
                DB::table('palavras_chave')->insert($novos);
            }
        }

        PalavraChave::query()
            ->whereNotIn('nome', array_values($nomesLower))
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(500, function ($chunk): void {
                PalavraChave::query()
                    ->whereIn('id', $chunk->pluck('id'))
                    ->update(['deleted_at' => now(), 'updated_at' => now()]);
            });
    }
}

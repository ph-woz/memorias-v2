<?php

namespace Database\Seeders;

use App\Models\Categoria;
use Database\Seeders\Concerns\CarregaTaxonomiasAdmin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategoriaSeeder extends Seeder
{
    use CarregaTaxonomiasAdmin;

    public function run(): void
    {
        $slugsMantidos = [];

        foreach ($this->taxonomiasDoAdmin()['categorias'] as $categoria) {
            $nome = (string) $categoria['nome'];
            $slug = Str::slug($nome);
            $slugsMantidos[] = $slug;

            $raiz = Categoria::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'parent_id' => null,
                    'nome' => $nome,
                    'slug' => $slug,
                    'foto' => null,
                    'conteudo' => null,
                    'seo_titulo' => Str::limit($nome.' | Memórias', 70, ''),
                    'seo_descricao' => null,
                    'seo_palavras_chave' => null,
                    'deleted_at' => null,
                ],
            );

            foreach ($categoria['filhos'] ?? [] as $filhoNome) {
                $filhoNome = (string) $filhoNome;
                $filhoSlug = Str::slug($filhoNome);
                $slugsMantidos[] = $filhoSlug;

                Categoria::withTrashed()->updateOrCreate(
                    ['slug' => $filhoSlug],
                    [
                        'parent_id' => $raiz->id,
                        'nome' => $filhoNome,
                        'slug' => $filhoSlug,
                        'foto' => null,
                        'conteudo' => null,
                        'seo_titulo' => Str::limit($filhoNome.' | '.$raiz->nome, 70, ''),
                        'seo_descricao' => null,
                        'seo_palavras_chave' => null,
                        'deleted_at' => null,
                    ],
                );
            }
        }

        Categoria::query()
            ->whereNotIn('slug', $slugsMantidos)
            ->orderByDesc('parent_id')
            ->get()
            ->each(fn (Categoria $categoria) => $categoria->delete());
    }
}

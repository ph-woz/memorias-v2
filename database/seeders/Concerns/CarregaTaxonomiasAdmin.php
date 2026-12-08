<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

trait CarregaTaxonomiasAdmin
{
    /**
     * @return array{
     *     tipos_artigos: list<string>,
     *     areas_tematicas: list<string>,
     *     categorias: list<array{nome: string, filhos: list<string>}>,
     *     palavras_chave: list<string>
     * }
     */
    protected function taxonomiasDoAdmin(): array
    {
        $caminho = database_path('data/admin-memorias-taxonomias.json');

        if (! is_file($caminho)) {
            throw new RuntimeException("Arquivo de taxonomias do admin não encontrado: {$caminho}");
        }

        /** @var array<string, mixed> $dados */
        $dados = json_decode((string) file_get_contents($caminho), true, 512, JSON_THROW_ON_ERROR);

        return [
            'tipos_artigos' => array_values(array_map('strval', $dados['tipos_artigos'] ?? [])),
            'areas_tematicas' => array_values(array_map('strval', $dados['areas_tematicas'] ?? [])),
            'categorias' => array_values($dados['categorias'] ?? []),
            'palavras_chave' => array_values(array_map('strval', $dados['palavras_chave'] ?? [])),
        ];
    }
}

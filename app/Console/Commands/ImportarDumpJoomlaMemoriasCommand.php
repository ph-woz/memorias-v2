<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Importacao\MapearArtigoJoomla;
use App\Support\Importacao\ReescreverUrlsMidiaLegado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ImportarDumpJoomlaMemoriasCommand extends Command
{
    protected $signature = 'memorias:importar-joomla
                            {--force : Confirma o wipe dos dados locais de domínio}
                            {--chunk=500 : Tamanho do lote de leitura/escrita}';

    protected $description = 'Apaga dados fake locais e importa o dump Joomla (connection legacy) com fidelidade de IDs';

    private const PREFIX = 'm6a39_wda_mem_';

    public function __construct(private readonly MapearArtigoJoomla $mapper)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Isso apaga artigos/taxonomias locais e reimporta do Joomla. Continuar?')) {
            $this->warn('Cancelado.');

            return self::FAILURE;
        }

        try {
            DB::connection('legacy')->getPdo();
        } catch (Throwable $e) {
            $this->error('Não foi possível conectar na connection legacy: '.$e->getMessage());

            return self::FAILURE;
        }

        $cadastrante = User::query()->orderBy('id')->first();

        if ($cadastrante === null) {
            $this->error('Nenhum usuário Laravel encontrado. Crie um user antes de importar.');

            return self::FAILURE;
        }

        $chunk = max(50, (int) $this->option('chunk'));

        $this->info('Usando cadastrante_id='.$cadastrante->id.' ('.$cadastrante->email.')');
        $this->wipeDominio();

        $contagens = [
            'tipos_artigos' => $this->importarTipos(),
            'areas_tematicas' => $this->importarAreas(),
            'palavras_chave' => $this->importarPalavrasChave($chunk),
            'categorias' => $this->importarCategorias($chunk),
            'categorias_extra' => $this->importarCategoriasExtra(),
            'artigos' => $this->importarArtigos($cadastrante->id, $chunk),
            'artigo_categoria' => $this->importarArtigoCategorias($chunk),
            'artigo_palavra_chave' => $this->importarArtigoPalavras($chunk),
            'artigo_area_tematica' => $this->importarArtigoAreas($chunk),
            'artigo_referencias' => $this->importarReferencias($chunk),
            'artigo_documentos' => $this->importarDocumentos($chunk),
            'artigo_autores' => $this->importarAutoresDeHtml($chunk),
        ];

        $this->newLine();
        $this->info('Importação concluída:');
        foreach ($contagens as $tabela => $total) {
            $this->line(sprintf('  %-24s %d', $tabela, $total));
        }

        $this->compararComLegacy();

        return self::SUCCESS;
    }

    private function wipeDominio(): void
    {
        $this->warn('Limpando tabelas de domínio…');

        Schema::disableForeignKeyConstraints();

        foreach ([
            'artigo_etiqueta',
            'artigo_area_tematica',
            'artigo_palavra_chave',
            'artigo_categoria',
            'artigo_autores',
            'artigo_referencias',
            'artigo_documentos',
            'artigo_importacoes',
            'artigos',
            'areas_tematicas',
            'palavras_chave',
            'categorias',
            'tipos_artigos',
        ] as $tabela) {
            if (Schema::hasTable($tabela)) {
                DB::table($tabela)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();
    }

    private function legacy(string $sufixo)
    {
        return DB::connection('legacy')->table(self::PREFIX.$sufixo);
    }

    private function importarTipos(): int
    {
        $this->info('Importando tipos_artigos…');
        $agora = now();
        $linhas = [];

        foreach ($this->legacy('tipo_artigo')->orderBy('id')->cursor() as $row) {
            $linhas[] = [
                'id' => (int) $row->id,
                'nome' => $this->mapper->texto($row->nome) ?? ('Tipo '.$row->id),
                'nome_lista' => $this->mapper->texto($row->nome_lista ?? null),
                'nome_artigo' => $this->mapper->texto($row->nome_artigo ?? null),
                'ativo' => (int) $row->ativo === 1,
                'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                'updated_at' => $this->mapper->data($row->data_alteracao) ?? $agora,
                'deleted_at' => null,
            ];
        }

        foreach (array_chunk($linhas, 200) as $lote) {
            DB::table('tipos_artigos')->insert($lote);
        }

        return count($linhas);
    }

    private function importarAreas(): int
    {
        $this->info('Importando areas_tematicas…');
        $agora = now();
        $linhas = [];
        $slugs = [];

        foreach ($this->legacy('area_tematica')->orderBy('id')->cursor() as $row) {
            $id = (int) $row->id;
            $nome = $this->mapper->textoDoHtml($row->nome_site)
                ?: ($this->mapper->texto($row->nome) ?? ('Área '.$id));
            $slug = $this->slugUnico(Str::slug($nome) ?: 'area-'.$id, $id, $slugs);
            $lixeira = (int) $row->lixeira === 1;

            $linhas[] = [
                'id' => $id,
                'nome' => $nome,
                'slug' => $slug,
                'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                'updated_at' => $this->mapper->data($row->data_alteracao) ?? $agora,
                'deleted_at' => $lixeira ? ($this->mapper->data($row->data_alteracao) ?? $agora) : null,
            ];
        }

        foreach (array_chunk($linhas, 200) as $lote) {
            DB::table('areas_tematicas')->insert($lote);
        }

        return count($linhas);
    }

    private function importarPalavrasChave(int $chunk): int
    {
        $this->info('Importando palavras_chave…');
        $total = 0;
        $agora = now();

        $this->legacy('keyword')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, $agora): void {
            $linhas = [];

            foreach ($rows as $row) {
                $id = (int) $row->id;
                $nome = $this->mapper->desfazerMojibake($this->mapper->texto($row->nome)) ?? ('keyword-'.$id);
                $nomeSite = $this->mapper->desfazerMojibake($this->mapper->texto($row->nome_site ?? null));
                $lixeira = (int) $row->lixeira === 1;

                $linhas[] = [
                    'id' => $id,
                    'nome' => Str::limit($nome, 160, ''),
                    'nome_html' => $nomeSite !== null ? Str::limit($nomeSite, 255, '') : null,
                    'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                    'updated_at' => $this->mapper->data($row->data_alteracao) ?? $agora,
                    'deleted_at' => $lixeira ? ($this->mapper->data($row->data_alteracao) ?? $agora) : null,
                ];
            }

            DB::table('palavras_chave')->insert($linhas);
            $total += count($linhas);
            $this->output->write('.');
        });

        $this->newLine();

        return $total;
    }

    private function importarCategorias(int $chunk): int
    {
        $this->info('Importando categorias…');
        $total = 0;
        $agora = now();
        $nomesUsados = [];
        $slugsUsados = [];

        // Duas passagens: primeiro sem parent_id (null), depois atualiza pais — ou FK off.
        Schema::disableForeignKeyConstraints();

        $this->legacy('categoria')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, &$nomesUsados, &$slugsUsados, $agora): void {
            $linhas = [];

            foreach ($rows as $row) {
                $id = (int) $row->id;
                $nomeBase = $this->mapper->texto($row->nome) ?? ('Categoria '.$id);
                $nome = $this->nomeUnico($nomeBase, $id, $nomesUsados);
                $slug = $this->slugUnico(
                    $this->mapper->texto($row->nome_url) ?: Str::slug($nomeBase) ?: 'categoria-'.$id,
                    $id,
                    $slugsUsados,
                );
                $parentId = (int) ($row->categoria_id ?? 0);
                $lixeira = (int) $row->lixeira === 1;
                $foto = $this->mapper->texto($row->imagem);

                if ($foto !== null && ! str_contains($foto, '/')) {
                    $foto = ReescreverUrlsMidiaLegado::PASTA_LOCAL.'/media/com_memorias/imagens/'.$foto;
                } elseif ($foto !== null) {
                    $foto = app(ReescreverUrlsMidiaLegado::class)->caminho($foto);
                }

                $linhas[] = [
                    'id' => $id,
                    'parent_id' => $parentId > 0 ? $parentId : null,
                    'nome' => $nome,
                    'slug' => $slug,
                    'foto' => $foto,
                    'conteudo' => $this->mapper->html($row->descricao),
                    'seo_titulo' => null,
                    'seo_descricao' => null,
                    'seo_palavras_chave' => null,
                    'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                    'updated_at' => $this->mapper->data($row->data_alteracao) ?? $agora,
                    'deleted_at' => $lixeira ? ($this->mapper->data($row->data_alteracao) ?? $agora) : null,
                ];
            }

            DB::table('categorias')->insert($linhas);
            $total += count($linhas);
            $this->output->write('.');
        });

        Schema::enableForeignKeyConstraints();
        $this->newLine();

        return $total;
    }

    private function importarCategoriasExtra(): int
    {
        $this->info('Importando categorias extras…');
        $agora = now();
        $linhas = [];
        $nomesUsados = DB::table('categorias')->pluck('nome')->flip()->all();
        $slugsUsados = DB::table('categorias')->pluck('slug')->flip()->all();

        Schema::disableForeignKeyConstraints();

        foreach ($this->legacy('categoria_extra')->orderBy('id')->cursor() as $row) {
            $origemId = (int) $row->id;
            $id = MapearArtigoJoomla::CATEGORIA_EXTRA_ID_OFFSET + $origemId;
            $nomeBase = $this->mapper->texto($row->nome) ?? ('Extra '.$origemId);
            $nome = $this->nomeUnico($nomeBase, $id, $nomesUsados);
            $slug = $this->slugUnico(
                $this->mapper->texto($row->url) ?: Str::slug($nomeBase) ?: 'extra-'.$origemId,
                $id,
                $slugsUsados,
            );
            $parentId = (int) ($row->categoria_id ?? 0);
            $lixeira = (int) $row->lixeira === 1;

            $linhas[] = [
                'id' => $id,
                'parent_id' => $parentId > 0 ? $parentId : null,
                'nome' => $nome,
                'slug' => $slug,
                'foto' => null,
                'conteudo' => $this->mapper->html($row->conteudo),
                'seo_titulo' => null,
                'seo_descricao' => null,
                'seo_palavras_chave' => null,
                'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                'updated_at' => $this->mapper->data($row->data_alteracao) ?? $agora,
                'deleted_at' => $lixeira ? ($this->mapper->data($row->data_alteracao) ?? $agora) : null,
            ];
        }

        if ($linhas !== []) {
            DB::table('categorias')->insert($linhas);
        }

        Schema::enableForeignKeyConstraints();

        return count($linhas);
    }

    private function importarArtigos(int $cadastranteId, int $chunk): int
    {
        $this->info('Importando artigos…');
        $total = 0;

        $this->legacy('artigo')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, $cadastranteId): void {
            $linhas = [];

            foreach ($rows as $row) {
                $linhas[] = $this->mapper->artigo($row, $cadastranteId);
            }

            DB::table('artigos')->insert($linhas);
            $total += count($linhas);
            $this->output->write('.');
        });

        $this->newLine();

        return $total;
    }

    private function importarArtigoCategorias(int $chunk): int
    {
        $this->info('Importando artigo_categoria…');
        $total = 0;
        $pares = [];

        $add = function (int $artigoId, int $categoriaId) use (&$pares, &$total): void {
            if ($artigoId <= 0 || $categoriaId <= 0) {
                return;
            }

            $chave = $artigoId.':'.$categoriaId;

            if (isset($pares[$chave])) {
                return;
            }

            $pares[$chave] = [
                'artigo_id' => $artigoId,
                'categoria_id' => $categoriaId,
            ];
            $total++;
        };

        $this->legacy('artigo')->select(['id', 'categoria_id'])->orderBy('id')->chunkById($chunk, function ($rows) use ($add): void {
            foreach ($rows as $row) {
                $add((int) $row->id, (int) $row->categoria_id);
            }
        });

        $this->legacy('artigo_categoria_extra')->orderBy('id')->chunkById($chunk, function ($rows) use ($add): void {
            foreach ($rows as $row) {
                $add(
                    (int) $row->artigo_id,
                    MapearArtigoJoomla::CATEGORIA_EXTRA_ID_OFFSET + (int) $row->categoria_extra_id,
                );
            }
        });

        $artigoIds = DB::table('artigos')->pluck('id')->flip();
        $categoriaIds = DB::table('categorias')->pluck('id')->flip();
        $validos = [];

        foreach ($pares as $par) {
            if (! isset($artigoIds[$par['artigo_id']], $categoriaIds[$par['categoria_id']])) {
                continue;
            }
            $validos[] = $par;
        }

        foreach (array_chunk($validos, 1000) as $lote) {
            DB::table('artigo_categoria')->insert($lote);
        }

        return count($validos);
    }

    private function importarArtigoPalavras(int $chunk): int
    {
        $this->info('Importando artigo_palavra_chave…');
        $total = 0;
        $artigoIds = DB::table('artigos')->pluck('id')->flip();
        $palavraIds = DB::table('palavras_chave')->pluck('id')->flip();

        $linhas = [];
        $vistos = [];
        $posicoes = [];

        // Ordem de exibição: "ordem" crescente (preenchida na fonte com a ordem vista no site legado) e, sem ordem, a de cadastro.
        $this->legacy('artigo_keyword')
            ->orderBy('artigo_id')
            ->orderByRaw('ordem IS NULL, ordem, id')
            ->lazy($chunk)
            ->each(function (object $row) use (&$total, &$linhas, &$vistos, &$posicoes, $artigoIds, $palavraIds): void {
                $artigoId = (int) $row->artigo_id;
                $palavraId = (int) $row->keyword_id;
                $chave = $artigoId.':'.$palavraId;

                if (! isset($artigoIds[$artigoId], $palavraIds[$palavraId]) || isset($vistos[$chave])) {
                    return;
                }

                $vistos[$chave] = true;
                $posicoes[$artigoId] = ($posicoes[$artigoId] ?? 0) + 1;
                $linhas[] = [
                    'artigo_id' => $artigoId,
                    'palavra_chave_id' => $palavraId,
                    'ordem' => $posicoes[$artigoId],
                ];

                if (count($linhas) >= 1000) {
                    DB::table('artigo_palavra_chave')->insert($linhas);
                    $total += count($linhas);
                    $linhas = [];
                    $this->output->write('.');
                }
            });

        if ($linhas !== []) {
            DB::table('artigo_palavra_chave')->insert($linhas);
            $total += count($linhas);
        }

        $this->newLine();

        return $total;
    }

    private function importarArtigoAreas(int $chunk): int
    {
        $this->info('Importando artigo_area_tematica…');
        $total = 0;
        $artigoIds = DB::table('artigos')->pluck('id')->flip();
        $areaIds = DB::table('areas_tematicas')->pluck('id')->flip();

        $this->legacy('artigo_area_tematica')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, $artigoIds, $areaIds): void {
            $linhas = [];
            $vistos = [];

            foreach ($rows as $row) {
                $artigoId = (int) $row->artigo_id;
                $areaId = (int) $row->area_tematica_id;
                $chave = $artigoId.':'.$areaId;

                if (! isset($artigoIds[$artigoId], $areaIds[$areaId]) || isset($vistos[$chave])) {
                    continue;
                }

                $vistos[$chave] = true;
                $linhas[] = [
                    'artigo_id' => $artigoId,
                    'area_tematica_id' => $areaId,
                ];
            }

            if ($linhas !== []) {
                DB::table('artigo_area_tematica')->insert($linhas);
                $total += count($linhas);
            }

            $this->output->write('.');
        });

        $this->newLine();

        return $total;
    }

    private function importarReferencias(int $chunk): int
    {
        $this->info('Importando artigo_referencias…');
        $total = 0;
        $agora = now();
        $artigoIds = DB::table('artigos')->pluck('id')->flip();
        $links = [];

        foreach ($this->legacy('link_references')->orderBy('id_references')->orderBy('ordem')->orderBy('id')->cursor() as $link) {
            $url = $this->mapper->texto($link->link);

            if ($url === null) {
                continue;
            }

            $links[(int) $link->id_references][] = [
                'texto' => $this->mapper->texto($link->texto) ?? 'Link',
                'url' => $url,
            ];
        }

        $this->legacy('references')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, $agora, $artigoIds, $links): void {
            $linhas = [];

            foreach ($rows as $row) {
                $artigoId = (int) $row->artigo_id;

                if (! isset($artigoIds[$artigoId])) {
                    continue;
                }

                $texto = $this->mapper->html($row->titulo)
                    ?? $this->mapper->html($row->nome)
                    ?? '';

                if ($texto === '') {
                    continue;
                }

                $linhas[] = [
                    'artigo_id' => $artigoId,
                    'texto' => $texto,
                    'rotulo_citacao' => $this->rotuloCitacao($row),
                    'links' => isset($links[(int) $row->id]) ? json_encode($links[(int) $row->id], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                    'ordem' => (int) ($row->ordem ?? 0),
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ];
            }

            if ($linhas !== []) {
                DB::table('artigo_referencias')->insert($linhas);
                $total += count($linhas);
            }

            $this->output->write('.');
        });

        $this->newLine();

        return $total;
    }

    private function importarDocumentos(int $chunk): int
    {
        $this->info('Importando artigo_documentos…');
        $total = 0;
        $agora = now();
        $artigoIds = DB::table('artigos')->pluck('id')->flip();

        $this->legacy('artigo_arquivo')->orderBy('id')->chunkById($chunk, function ($rows) use (&$total, $agora, $artigoIds): void {
            $linhas = [];

            foreach ($rows as $row) {
                $artigoId = (int) $row->artigo_id;

                if (! isset($artigoIds[$artigoId])) {
                    continue;
                }

                $titulo = $this->mapper->texto($row->nome)
                    ?? $this->mapper->texto($row->nome_original)
                    ?? 'Documento';
                $arquivo = $this->mapper->texto($row->arquivo);
                $nomeOriginal = $this->mapper->texto($row->nome_original);
                // Sem binário: o Joomla redireciona o download para a URL guardada em nome_original (ex.: HTML).
                $urlExterna = $arquivo === null && $nomeOriginal !== null && preg_match('#^https?://#i', $nomeOriginal) === 1
                    ? $nomeOriginal
                    : null;

                $linhas[] = [
                    'id' => (int) $row->id,
                    'artigo_id' => $artigoId,
                    'titulo' => Str::limit($titulo, 255, ''),
                    'arquivo' => $arquivo !== null
                        ? Str::limit(ReescreverUrlsMidiaLegado::PASTA_LOCAL.'/arquivos/'.basename($arquivo), 255, '')
                        : null,
                    'nome_original' => $urlExterna === null ? $nomeOriginal : null,
                    'url' => $urlExterna !== null ? Str::limit($urlExterna, 2048, '') : null,
                    'ordem' => (int) ($row->ordem ?? 0),
                    'created_at' => $this->mapper->data($row->data_registro) ?? $agora,
                    'updated_at' => $this->mapper->data($row->data_registro) ?? $agora,
                ];
            }

            if ($linhas !== []) {
                DB::table('artigo_documentos')->insert($linhas);
                $total += count($linhas);
            }

            $this->output->write('.');
        });

        $this->newLine();

        return $total;
    }

    private function importarAutoresDeHtml(int $chunk): int
    {
        $this->info('Derivando artigo_autores a partir de autores_html…');
        $total = 0;

        DB::table('artigos')
            ->select(['id', 'autores_html'])
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use (&$total): void {
                $linhas = [];

                foreach ($rows as $row) {
                    foreach ($this->mapper->autoresDoHtml((int) $row->id, $row->autores_html) as $autor) {
                        $linhas[] = $autor;
                    }
                }

                foreach (array_chunk($linhas, 1000) as $lote) {
                    DB::table('artigo_autores')->insert($lote);
                    $total += count($lote);
                }

                $this->output->write('.');
            });

        $this->newLine();

        return $total;
    }

    /**
     * @param  array<string, int|string>  $usados
     */
    /**
     * No legado, "nome" é o rótulo autor-ano da citação (só quando "titulo" traz o texto completo).
     * Mantido literal, sem trim: o Joomla procura exatamente essa string no corpo do artigo.
     */
    private function rotuloCitacao(object $row): ?string
    {
        $rotulo = (string) ($row->nome ?? '');

        if (trim($rotulo) === '' || $this->mapper->html($row->titulo) === null || mb_strlen($rotulo) > 255) {
            return null;
        }

        return $rotulo;
    }

    private function nomeUnico(string $nome, int $id, array &$usados): string
    {
        $base = Str::limit($nome, 240, '');
        $candidato = $base;

        if (isset($usados[$candidato])) {
            $candidato = Str::limit($base.' ('.$id.')', 255, '');
        }

        $usados[$candidato] = $id;

        return $candidato;
    }

    /**
     * @param  array<string, int|string>  $usados
     */
    private function slugUnico(string $slug, int $id, array &$usados): string
    {
        $base = Str::slug($slug);
        if ($base === '') {
            $base = 'item-'.$id;
        }

        $base = Str::limit($base, 240, '');
        $candidato = $base;

        if (isset($usados[$candidato])) {
            $candidato = Str::limit($base.'-'.$id, 255, '');
        }

        $usados[$candidato] = $id;

        return $candidato;
    }

    private function compararComLegacy(): void
    {
        $this->newLine();
        $this->info('Comparativo origem (legacy) × destino:');

        $pares = [
            ['tipos_artigos', 'tipo_artigo'],
            ['areas_tematicas', 'area_tematica'],
            ['palavras_chave', 'keyword'],
            ['artigos', 'artigo'],
            ['artigo_referencias', 'references'],
            ['artigo_documentos', 'artigo_arquivo'],
        ];

        foreach ($pares as [$destino, $origem]) {
            $origemCount = $this->legacy($origem)->count();
            $destinoCount = DB::table($destino)->count();
            $this->line(sprintf(
                '  %-22s legacy=%-7d app=%-7d %s',
                $destino,
                $origemCount,
                $destinoCount,
                $origemCount === $destinoCount ? 'OK' : 'DIFF',
            ));
        }

        $catsLegacy = $this->legacy('categoria')->count() + $this->legacy('categoria_extra')->count();
        $catsApp = DB::table('categorias')->count();
        $this->line(sprintf(
            '  %-22s legacy=%-7d app=%-7d %s',
            'categorias(+extra)',
            $catsLegacy,
            $catsApp,
            $catsLegacy === $catsApp ? 'OK' : 'DIFF',
        ));
    }
}

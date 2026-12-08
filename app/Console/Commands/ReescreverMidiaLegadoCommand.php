<?php

namespace App\Console\Commands;

use App\Support\Importacao\ReescreverUrlsMidiaLegado;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReescreverMidiaLegadoCommand extends Command
{
    protected $signature = 'memorias:reescrever-midia-legado
                            {--chunk=200 : Tamanho do lote}';

    protected $description = 'Reescreve URLs relativas de mídia no HTML importado para o site legado (produção)';

    public function __construct(private readonly ReescreverUrlsMidiaLegado $midias)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $chunk = max(50, (int) $this->option('chunk'));
        $base = $this->midias->base();

        $this->info("Base legado: {$base}");

        $artigos = $this->reescreverArtigos($chunk);
        $categorias = $this->reescreverCategorias($chunk);
        $referencias = $this->reescreverReferencias($chunk);

        $this->info("Artigos atualizados: {$artigos}");
        $this->info("Categorias atualizadas: {$categorias}");
        $this->info("Referências atualizadas: {$referencias}");

        return self::SUCCESS;
    }

    private function reescreverArtigos(int $chunk): int
    {
        $this->info('Reescrevendo mídia em artigos…');
        $atualizados = 0;
        $campos = [
            'titulo',
            'resumo',
            'conteudo',
            'autores_html',
            'endereco_instituicoes',
            'autor_correspondente',
        ];

        DB::table('artigos')
            ->select(array_merge(['id'], $campos))
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use (&$atualizados, $campos): void {
                foreach ($rows as $row) {
                    $dados = [];

                    foreach ($campos as $campo) {
                        $original = $row->{$campo};

                        if (! is_string($original) || $original === '') {
                            continue;
                        }

                        $novo = $this->midias->html($original);

                        if ($novo !== $original) {
                            $dados[$campo] = $novo;
                        }
                    }

                    if ($dados === []) {
                        continue;
                    }

                    DB::table('artigos')->where('id', $row->id)->update($dados);
                    $atualizados++;
                }

                $this->output->write('.');
            });

        $this->newLine();

        return $atualizados;
    }

    private function reescreverCategorias(int $chunk): int
    {
        $this->info('Reescrevendo mídia em categorias…');
        $atualizados = 0;

        DB::table('categorias')
            ->select(['id', 'conteudo', 'foto'])
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use (&$atualizados): void {
                foreach ($rows as $row) {
                    $dados = [];

                    if (is_string($row->conteudo) && $row->conteudo !== '') {
                        $novo = $this->midias->html($row->conteudo);

                        if ($novo !== $row->conteudo) {
                            $dados['conteudo'] = $novo;
                        }
                    }

                    if (is_string($row->foto) && $row->foto !== ''
                        && ! str_starts_with($row->foto, 'http://')
                        && ! str_starts_with($row->foto, 'https://')) {
                        $dados['foto'] = $this->midias->caminho($row->foto);
                    }

                    if ($dados === []) {
                        continue;
                    }

                    DB::table('categorias')->where('id', $row->id)->update($dados);
                    $atualizados++;
                }

                $this->output->write('.');
            });

        $this->newLine();

        return $atualizados;
    }

    private function reescreverReferencias(int $chunk): int
    {
        $this->info('Reescrevendo mídia em referências…');
        $atualizados = 0;

        DB::table('artigo_referencias')
            ->select(['id', 'texto'])
            ->orderBy('id')
            ->chunkById($chunk, function ($rows) use (&$atualizados): void {
                foreach ($rows as $row) {
                    if (! is_string($row->texto) || $row->texto === '') {
                        continue;
                    }

                    $novo = $this->midias->html($row->texto);

                    if ($novo === $row->texto) {
                        continue;
                    }

                    DB::table('artigo_referencias')->where('id', $row->id)->update(['texto' => $novo]);
                    $atualizados++;
                }

                $this->output->write('.');
            });

        $this->newLine();

        return $atualizados;
    }
}

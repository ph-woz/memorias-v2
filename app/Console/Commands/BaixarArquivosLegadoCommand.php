<?php

namespace App\Console\Commands;

use App\Support\Importacao\ReescreverUrlsMidiaLegado;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BaixarArquivosLegadoCommand extends Command
{
    protected $signature = 'memorias:baixar-arquivos-legado
                            {--somente= : "documentos" ou "midia"}
                            {--concorrencia=8 : Downloads simultâneos}
                            {--limite=0 : Máximo de arquivos (0 = todos)}';

    protected $description = 'Baixa do site legado os PDFs dos artigos e a mídia referenciada no HTML para storage/app/public/legado (idempotente)';

    private const LOG_FALHAS = 'logs/arquivos-legado-falhas.csv';

    /**
     * @var array<string, string> caminho no disco => nome original esperado no Content-Disposition
     */
    private array $nomesEsperados = [];

    public function __construct(private readonly ReescreverUrlsMidiaLegado $midias)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $somente = (string) $this->option('somente');
        $pendentes = [];

        if ($somente === '' || $somente === 'documentos') {
            $pendentes += $this->documentos();
        }

        if ($somente === '' || $somente === 'midia') {
            $pendentes += $this->midia();
        }

        $disco = Storage::disk('public');
        $pendentes = array_filter($pendentes, fn (string $url, string $caminho): bool => ! $disco->exists($caminho), ARRAY_FILTER_USE_BOTH);

        $limite = (int) $this->option('limite');

        if ($limite > 0) {
            $pendentes = array_slice($pendentes, 0, $limite, true);
        }

        $this->info(count($pendentes).' arquivo(s) a baixar de '.$this->midias->base());

        if ($pendentes === []) {
            return self::SUCCESS;
        }

        $falhas = [];
        $baixados = 0;
        $barra = $this->output->createProgressBar(count($pendentes));

        foreach (array_chunk($pendentes, max(1, (int) $this->option('concorrencia')), true) as $lote) {
            try {
                $respostas = Http::pool(fn (Pool $pool): array => array_map(
                    fn (string $url): mixed => $pool->as($url)
                        ->withOptions(['verify' => false])
                        ->withUserAgent('memorias-migracao')
                        ->timeout(180)
                        ->retry(3, 2000, throw: false)
                        ->get($url),
                    array_values($lote),
                ));
            } catch (Throwable $e) {
                $respostas = [];
            }

            foreach ($lote as $caminho => $url) {
                $resposta = $respostas[$url] ?? null;
                $erro = $this->validar($resposta, $caminho);

                if ($erro !== null) {
                    $falhas[] = [$caminho, $url, $erro];
                } else {
                    $disco->put($caminho, $resposta->body());
                    $baixados++;
                }

                $barra->advance();
            }
        }

        $barra->finish();
        $this->newLine();
        $this->info("Baixados: {$baixados}. Falhas: ".count($falhas).'.');

        if ($falhas !== []) {
            $linhas = array_map(fn (array $falha): string => implode(';', $falha), $falhas);
            Storage::disk('local')->put(self::LOG_FALHAS, "caminho;url;erro\n".implode("\n", $linhas)."\n");
            $this->warn('Falhas registradas em storage/app/private/'.self::LOG_FALHAS);
        }

        return self::SUCCESS;
    }

    /**
     * @return array<string, string> caminho no disco public => URL de download no legado
     */
    private function documentos(): array
    {
        $prefixo = ReescreverUrlsMidiaLegado::PASTA_LOCAL.'/arquivos/';

        return DB::table('artigo_documentos')
            ->where('arquivo', 'like', $prefixo.'%')
            ->orderBy('id')
            ->get(['id', 'arquivo', 'nome_original'])
            ->mapWithKeys(function (object $documento): array {
                if (filled($documento->nome_original)) {
                    $this->nomesEsperados[$documento->arquivo] = (string) $documento->nome_original;
                }

                return [$documento->arquivo => $this->midias->base().'/article/'.$documento->id.'?task=artigo.download'];
            })
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function midia(): array
    {
        $caminhos = [];
        $coletar = function (?string $html) use (&$caminhos): void {
            foreach ($this->midias->arquivosLocais($html) as $caminho) {
                $caminhos[$caminho] = true;
            }
        };

        $campos = ['titulo', 'resumo', 'conteudo', 'autores_html', 'endereco_instituicoes', 'autor_correspondente'];

        DB::table('artigos')->select(array_merge(['id'], $campos))->orderBy('id')
            ->chunkById(500, function ($artigos) use ($campos, $coletar): void {
                foreach ($artigos as $artigo) {
                    foreach ($campos as $campo) {
                        $coletar($artigo->{$campo});
                    }
                }
            });

        DB::table('artigo_referencias')->select(['id', 'texto'])->where('texto', 'like', '%/storage/%')
            ->orderBy('id')
            ->chunkById(1000, function ($referencias) use ($coletar): void {
                foreach ($referencias as $referencia) {
                    $coletar($referencia->texto);
                }
            });

        DB::table('categorias')->select(['id', 'conteudo', 'foto'])->orderBy('id')
            ->chunkById(500, function ($categorias) use ($coletar, &$caminhos): void {
                foreach ($categorias as $categoria) {
                    $coletar($categoria->conteudo);

                    if (is_string($categoria->foto) && str_starts_with($categoria->foto, ReescreverUrlsMidiaLegado::PASTA_LOCAL.'/')) {
                        $caminhos[$categoria->foto] = true;
                    }
                }
            });

        $resultado = [];

        foreach (array_keys($caminhos) as $caminho) {
            $resultado[$caminho] = $this->midias->urlDeOrigem($caminho);
        }

        return $resultado;
    }

    private function validar(mixed $resposta, string $caminho): ?string
    {
        if ($resposta instanceof Throwable) {
            return 'erro de conexão: '.str_replace(["\n", ';'], ' ', mb_substr($resposta->getMessage(), 0, 150));
        }

        if (! $resposta instanceof Response) {
            return 'sem resposta';
        }

        if ($resposta->status() !== 200) {
            return 'HTTP '.$resposta->status();
        }

        $tipo = strtolower((string) $resposta->header('Content-Type'));
        $extensao = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));

        if (str_contains($tipo, 'text/html') && ! in_array($extensao, ['htm', 'html'], true)) {
            return 'retornou HTML ('.$tipo.')';
        }

        if (isset($this->nomesEsperados[$caminho])
            && preg_match('/filename="?([^";]+)"?/i', $resposta->header('Content-Disposition'), $nome) === 1
            && trim($nome[1]) !== trim($this->nomesEsperados[$caminho])) {
            return 'anexo diferente do esperado ('.trim($nome[1]).')';
        }

        $esperado = $resposta->header('Content-Length');

        if ($esperado !== '' && (int) $esperado !== strlen($resposta->body())) {
            return 'tamanho incompleto';
        }

        return null;
    }
}

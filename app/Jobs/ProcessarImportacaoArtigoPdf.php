<?php

namespace App\Jobs;

use App\Actions\Artigos\CriarArtigoAPartirDaExtracaoPdfAction;
use App\Ai\Agents\ExtrairArtigoDoPdf;
use App\Exceptions\ImportacaoArtigoCanceladaException;
use App\Models\ArtigoImportacao;
use App\Support\Ai\ExtrairArtigoComGemini;
use App\Support\Ai\FormatarConteudoRicoComGemini;
use App\Support\Ai\FormatarTabelaPdfComGemini;
use App\Support\Artigos\EnriquecerHtmlLiteralDoPdf;
use App\Support\Artigos\ExtrairImagensDoPdf;
use App\Support\Artigos\ExtrairTextoPdf;
use App\Support\Artigos\ExtrairTextoTabelasDoPdf;
use App\Support\Artigos\ExtrairTrechosNegritoDoPdf;
use App\Support\Artigos\MontarArtigoLiteralDoPdf;
use App\Support\Artigos\NormalizarMetadadosEditoriaisPdf;
use App\Support\Artigos\ObterHtmlOriginalDoArtigoPorDoi;
use App\Support\Artigos\PreferirConteudoHtmlOriginal;
use App\Support\Artigos\RefinarMetadadosExtracaoPdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Files;
use Throwable;

class ProcessarImportacaoArtigoPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Sem limite de tempo: PDFs pesados e várias chamadas Gemini podem levar muito.
     * O Horizon e o redis retry_after também precisam permitir execução longa.
     */
    public int $timeout = 0;

    /** @var list<int> */
    public array $backoff = [20, 60, 120];

    private bool $usouFallbackIa = false;

    public function __construct(public ArtigoImportacao $importacao) {}

    public function handle(
        CriarArtigoAPartirDaExtracaoPdfAction $criarArtigo,
        ExtrairTextoPdf $extrairTextoPdf,
        ExtrairArtigoComGemini $extrairComGemini,
        RefinarMetadadosExtracaoPdf $refinarMetadados,
        MontarArtigoLiteralDoPdf $montarLiteral,
        ExtrairImagensDoPdf $extrairImagens,
        ExtrairTextoTabelasDoPdf $extrairTextoTabelas,
        ExtrairTrechosNegritoDoPdf $extrairNegritoPdf,
        FormatarConteudoRicoComGemini $formatarRico,
        FormatarTabelaPdfComGemini $formatarTabela,
        EnriquecerHtmlLiteralDoPdf $enriquecerHtml,
        NormalizarMetadadosEditoriaisPdf $normalizarMetadados,
        ObterHtmlOriginalDoArtigoPorDoi $obterHtmlOriginal,
        PreferirConteudoHtmlOriginal $preferirHtmlOriginal,
    ): void {
        $this->importacao->refresh();

        if ($this->importacao->status->estaFinalizada()) {
            return;
        }

        try {
            $this->atualizarProgressoEtapa(5, 'Iniciando importação...');

            $usuario = $this->importacao->user;

            if ($usuario === null) {
                $this->importacao->marcarComoFalhou('Usuário da importação não encontrado.');

                return;
            }

            $provider = is_string(config('ai.default')) ? config('ai.default') : 'openai';
            $model = is_string(config('ai.models.text')) ? config('ai.models.text') : null;
            $modelTexto = filled($model)
                ? $model
                : ($provider === 'anthropic' ? 'claude-sonnet-5-5' : 'gemini-3.8-flash');
            $geminiHabilitado = (bool) config('ai.gemini_enabled', true);
            $usarIa = true;

            if (! $geminiHabilitado && $provider === 'gemini') {
                $provider = 'local';
                $usarIa = false;
            }

            $this->atualizarProgressoEtapa(15, 'Extraindo texto do PDF...');
            $textoPdf = $extrairTextoPdf->deCaminhoPublico($this->importacao->pdf_path);

            if (mb_strlen($textoPdf) < 500) {
                throw new \RuntimeException(
                    'O PDF não possui texto extraível suficiente para importação literal fiel ao original.'
                );
            }

            $this->atualizarProgressoEtapa(30, 'Extraindo dados com IA...');
            $metadados = [];

            if (! $usarIa) {
                $this->marcarFallbackIa(
                    40,
                    'Gemini desligado (AI_GEMINI_ENABLED=false). Continuando pelo layout do PDF...',
                );
            } else {
                try {
                    $metadados = $provider === 'gemini'
                        ? $extrairComGemini->extrairMetadados($textoPdf, $modelTexto)
                        : $this->extrairMetadadosComLaravelAi($textoPdf, $provider, $modelTexto);
                } catch (ImportacaoArtigoCanceladaException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    Log::warning('IA indisponível na importação de PDF; usando heurísticas do layout.', [
                        'importacao_id' => $this->importacao->id,
                        'exception' => $exception->getMessage(),
                    ]);
                    $this->marcarFallbackIa(
                        40,
                        'IA indisponível (limite ou falha da API). Continuando pelo layout do PDF...',
                    );
                }
            }

            $this->atualizarProgressoEtapa(55, 'Organizando campos literais...');
            $metadados = $refinarMetadados->refinar($textoPdf, $metadados);

            if (trim((string) ($metadados['titulo'] ?? '')) === '') {
                throw new \RuntimeException('Não foi possível localizar o título literal do artigo no PDF.');
            }

            $extracao = $montarLiteral->montar($textoPdf, $metadados);
            $extracao = $this->enriquecerCamposMetadadoHtml($extracao, $enriquecerHtml, $normalizarMetadados);

            $this->atualizarProgressoEtapa(65, 'Extraindo imagens e tipografia do PDF...');
            $imagens = $extrairImagens->deCaminhoPublico($this->importacao->pdf_path);
            $textosTabelas = $extrairTextoTabelas->deCaminhoPublico($this->importacao->pdf_path);
            $trechosNegritoPdf = $extrairNegritoPdf->deCaminhoPublico($this->importacao->pdf_path);

            $this->atualizarProgressoEtapa(75, 'Formatando tipografia rica a partir do PDF...');
            $extracao = $this->aplicarTipografiaRica(
                $extracao,
                $textoPdf,
                $imagens,
                $trechosNegritoPdf,
                $provider,
                $modelTexto,
                $formatarRico,
                $enriquecerHtml,
            );

            $this->atualizarProgressoEtapa(85, 'Enriquecendo metadados do HTML publicado (sem substituir o corpo do PDF)...');
            $extracao = $this->preferirHtmlPublicadoSeCompativel(
                $extracao,
                $textoPdf,
                $obterHtmlOriginal,
                $preferirHtmlOriginal,
                $enriquecerHtml,
                $normalizarMetadados,
                $imagens,
                $trechosNegritoPdf,
            );

            $tabelaPreferida = '';
            if ($textosTabelas !== [] && $provider === 'gemini') {
                $this->atualizarProgressoEtapa(88, 'Montando TABLE I com modelo Gemini mais capaz...');
                $resultadoTabela = $formatarTabela->montarComFallbackLocal(
                    $this->importacao->pdf_path,
                    $textosTabelas,
                    $modelTexto,
                );
                $tabelaPreferida = $resultadoTabela['html'];

                if (! $resultadoTabela['usado_ia']) {
                    $this->marcarFallbackIa(
                        88,
                        'IA indisponível na tabela. Montando TABLE I pelo parser local do PDF...',
                    );
                }
            }

            $extracao['conteudo_html'] = $enriquecerHtml->garantirTabelaHtml(
                (string) ($extracao['conteudo_html'] ?? ''),
                $textosTabelas,
                $tabelaPreferida !== '' ? $tabelaPreferida : null,
            );

            $this->atualizarProgressoEtapa(90, 'Criando rascunho do artigo...');
            $artigo = $criarArtigo->handle($this->importacao, $extracao, $usuario);
            $this->importacao->marcarComoConcluida($artigo);

            if ($this->usouFallbackIa) {
                $this->importacao->forceFill([
                    'etapa' => 'Concluída — IA indisponível; usado layout do PDF',
                ])->save();
            }
        } catch (ImportacaoArtigoCanceladaException) {
            return;
        }
    }

    /**
     * @param  array<string, mixed>  $extracao
     * @param  list<array{path: string, url: string, alt?: string}>  $imagens
     * @param  list<string>  $trechosNegritoPdf
     * @return array<string, mixed>
     */
    private function aplicarTipografiaRica(
        array $extracao,
        string $textoPdf,
        array $imagens,
        array $trechosNegritoPdf,
        string $provider,
        string $modelTexto,
        FormatarConteudoRicoComGemini $formatarRico,
        EnriquecerHtmlLiteralDoPdf $enriquecerHtml,
    ): array {
        $conteudoBase = (string) ($extracao['conteudo_html'] ?? '');
        $htmlLocal = $enriquecerHtml->polir($conteudoBase, $imagens, $trechosNegritoPdf);
        $htmlFinal = $htmlLocal;

        // Tipografia rica via Gemini; com Claude/outros providers o layout local do PDF prevalece.
        if ($provider === 'gemini' && ! $this->usouFallbackIa) {
            try {
                $rico = $formatarRico->formatarComFallback(
                    $this->importacao->pdf_path,
                    $textoPdf,
                    $modelTexto,
                    $imagens,
                );

                $htmlGemini = trim((string) ($rico['conteudo_html'] ?? ''));

                if ($htmlGemini !== '' && $this->htmlRicoPreferivelAoLocal($htmlGemini, $htmlLocal)) {
                    $htmlFinal = $enriquecerHtml->polir($htmlGemini, $imagens, $trechosNegritoPdf);

                    if (filled($rico['resumo_html'])) {
                        $resumoHtml = $enriquecerHtml->polirCampoRico((string) $rico['resumo_html']);

                        if ($resumoHtml !== '') {
                            $extracao['resumo'] = $resumoHtml;
                        }
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Formatação rica via Gemini falhou; mantendo tipografia local do PDF.', [
                    'importacao_id' => $this->importacao->id,
                    'exception' => $exception->getMessage(),
                ]);
                $this->marcarFallbackIa(
                    76,
                    'IA indisponível na tipografia. Mantendo layout local do PDF...',
                );
            }
        }

        $extracao['conteudo_html'] = $htmlFinal;

        return $extracao;
    }

    private function marcarFallbackIa(int $progresso, string $mensagem): void
    {
        $this->usouFallbackIa = true;
        $this->importacao->atualizarProgresso($progresso, $mensagem);
    }

    private function atualizarProgressoEtapa(int $progresso, string $etapa): void
    {
        if ($this->usouFallbackIa) {
            $etapa = 'IA indisponível — '.$etapa;
        }

        $this->importacao->atualizarProgresso($progresso, $etapa);
    }

    private function htmlRicoPreferivelAoLocal(string $htmlGemini, string $htmlLocal): bool
    {
        $textoGemini = trim(html_entity_decode(strip_tags($htmlGemini), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $textoLocal = trim(html_entity_decode(strip_tags($htmlLocal), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($textoGemini === '' || mb_strlen($textoGemini) < 400) {
            return false;
        }

        // Descarta respostas que claramente misturam abstract/cabeçalho.
        if (preg_match('/\b(key words?|doi:|corresponding author)\b/iu', $textoGemini) === 1) {
            return false;
        }

        // Exige que o HTML da IA comece no mesmo trecho literal do corpo local.
        $localNorm = trim(preg_replace('/\s+/u', ' ', $textoLocal) ?? $textoLocal);
        $geminiNorm = trim(preg_replace('/\s+/u', ' ', $textoGemini) ?? $textoGemini);
        $inicioGemini = mb_substr($geminiNorm, 0, 48);
        $posInicio = $inicioGemini !== '' ? mb_stripos($localNorm, $inicioGemini) : false;

        if ($posInicio === false || $posInicio > 120) {
            return false;
        }

        $score = static function (string $html): int {
            return preg_match_all('/<em\b/i', $html)
                + preg_match_all('/<strong\b/i', $html)
                + preg_match_all('/<sup\b/i', $html)
                + preg_match_all('/<img\b/i', $html)
                + (preg_match_all('/<table\b/i', $html) * 8)
                + (int) min(30, preg_match_all('/<p\b/i', $html));
        };

        return $score($htmlGemini) >= max(12, (int) floor($score($htmlLocal) * 0.8));
    }

    /**
     * @param  array<string, mixed>  $extracao
     * @param  list<array{path: string, url: string, alt?: string}>  $imagens
     * @param  list<string>  $trechosNegritoPdf
     * @return array<string, mixed>
     */
    private function preferirHtmlPublicadoSeCompativel(
        array $extracao,
        string $textoPdf,
        ObterHtmlOriginalDoArtigoPorDoi $obterHtmlOriginal,
        PreferirConteudoHtmlOriginal $preferirHtmlOriginal,
        EnriquecerHtmlLiteralDoPdf $enriquecerHtml,
        NormalizarMetadadosEditoriaisPdf $normalizarMetadados,
        array $imagens,
        array $trechosNegritoPdf = [],
    ): array {
        $doi = trim((string) ($extracao['doi'] ?? ''));

        if ($doi === '') {
            return $extracao;
        }

        try {
            $htmlOriginal = $obterHtmlOriginal->obter($doi);

            if ($htmlOriginal === null) {
                return $extracao;
            }

            // Metadados do portal; corpo tipográfico permanece o do PDF.
            $mesclado = $preferirHtmlOriginal->preferir($extracao, $htmlOriginal, $textoPdf);

            // Garante negrito/imagens do PDF no corpo (nunca troca o corpo pelo SciELO).
            $mesclado['conteudo_html'] = $enriquecerHtml->polir(
                (string) ($mesclado['conteudo_html'] ?? ''),
                $imagens,
                $trechosNegritoPdf,
            );

            return $this->enriquecerCamposMetadadoHtml($mesclado, $enriquecerHtml, $normalizarMetadados);
        } catch (Throwable $exception) {
            Log::warning('Não foi possível obter HTML original publicado; mantendo conteúdo do PDF.', [
                'importacao_id' => $this->importacao->id,
                'doi' => $doi,
                'exception' => $exception->getMessage(),
            ]);

            return $extracao;
        }
    }

    /**
     * @param  array<string, mixed>  $extracao
     * @return array<string, mixed>
     */
    private function enriquecerCamposMetadadoHtml(
        array $extracao,
        EnriquecerHtmlLiteralDoPdf $enriquecerHtml,
        NormalizarMetadadosEditoriaisPdf $normalizarMetadados,
    ): array {
        foreach (['resumo', 'endereco_instituicoes', 'autor_correspondente'] as $campo) {
            $valor = trim((string) ($extracao[$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            $extracao[$campo] = match ($campo) {
                'endereco_instituicoes' => $normalizarMetadados->enderecoInstituicoes($valor),
                'autor_correspondente' => $normalizarMetadados->autorCorrespondente($valor),
                default => $enriquecerHtml->polirCampoRico($valor),
            };
        }

        return $extracao;
    }

    /**
     * @return array<string, mixed>
     */
    private function extrairMetadadosComLaravelAi(string $textoPdf, string $provider, ?string $model): array
    {
        $prompt = "Localize metadados e marcadores literais no texto do PDF abaixo. Não reescreva nada. Não devolva o corpo do artigo.\n\nTEXTO DO PDF:\n"
            .Str::limit($textoPdf, 80000, '');

        try {
            $response = (new ExtrairArtigoDoPdf)->prompt(
                $prompt,
                attachments: mb_strlen($textoPdf) < 500
                    ? [Files\Document::fromStorage($this->importacao->pdf_path, 'public')]
                    : [],
                provider: $provider,
                model: filled($model) ? $model : null,
                timeout: 900,
            );
        } catch (ProviderOverloadedException $exception) {
            throw new \RuntimeException(
                'O provedor de IA está temporariamente sobrecarregado. Tente novamente em alguns minutos.',
                previous: $exception,
            );
        }

        return $response->toArray();
    }

    public function failed(?Throwable $exception): void
    {
        $this->importacao->refresh();

        if ($this->importacao->status->estaFinalizada()) {
            return;
        }

        if ($exception instanceof ImportacaoArtigoCanceladaException) {
            return;
        }

        $mensagem = $exception?->getMessage() ?: 'Falha desconhecida ao importar o PDF.';

        Log::error('Falha ao processar importação de artigo via PDF.', [
            'importacao_id' => $this->importacao->id,
            'exception' => $mensagem,
        ]);

        $this->importacao->marcarComoFalhou($mensagem);
    }
}

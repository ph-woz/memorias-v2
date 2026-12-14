<?php

namespace App\Support\Artigos;

/**
 * Remove a numeração inicial da referência: a ordem no CMS/`<ol>` define o número.
 * Evita "71. 71. Autor…" quando o texto ainda traz "71." / "71 " / "[71]".
 */
class NormalizarTextoReferencia
{
    public function __invoke(string $texto): string
    {
        return $this->normalizar($texto);
    }

    /**
     * @param  bool  $removerNumeracao  false exibe o texto como gravado (o legado mostra "27. 27. Autor…")
     */
    public function normalizar(string $texto, bool $removerNumeracao = true): string
    {
        $texto = trim(html_entity_decode(strip_tags(HtmlInlineSeguro::escaparMenorQueSolto($texto)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;
        $texto = trim($texto);

        if (! $removerNumeracao) {
            return $texto;
        }

        // "01." / "1." / "1)" / "[1]" / "1 " no início.
        $texto = preg_replace('/^(?:\[\d{1,3}\]|\d{1,3}[.)]?)\s+/u', '', $texto) ?? $texto;

        return trim($texto);
    }

    /**
     * Igual a normalizar(), mas preservando itálico/negrito/sobrescrito da referência.
     */
    public function normalizarHtml(string $texto, bool $removerNumeracao = true): string
    {
        $html = HtmlInlineSeguro::limpar($texto);

        if (! $removerNumeracao) {
            return trim($html);
        }

        return trim((string) (preg_replace('/^(?:\[\d{1,3}\]|\d{1,3}[.)]?)\s+/u', '', $html) ?? $html));
    }
}

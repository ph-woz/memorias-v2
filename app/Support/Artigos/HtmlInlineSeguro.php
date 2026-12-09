<?php

namespace App\Support\Artigos;

/**
 * Mantém só a tipografia inline (itálico, negrito, sobrescrito…) de trechos curtos vindos
 * do legado — keywords e referências — sem atributos, blocos ou scripts.
 */
class HtmlInlineSeguro
{
    private const TAGS_PERMITIDAS = ['em', 'i', 'strong', 'b', 'sup', 'sub', 'u'];

    public static function limpar(string $html): string
    {
        // O legado às vezes guarda a marcação já codificada ("&lt;p&gt;…", até em dobro) e a
        // exibe decodificada: desfaz a codificação antes de filtrar as tags.
        for ($tentativa = 0; $tentativa < 3 && preg_match('/&(?:amp;)*lt;\/?[a-z]/i', $html) === 1; $tentativa++) {
            $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        // "<" que não abre tag é texto (ex.: DOI SICI "…2:6<392::aid-cbic392>3.0.co;2-n").
        $html = self::escaparMenorQueSolto($html);
        $html = str_ireplace(['<br>', '<br/>', '<br />'], ' ', $html);
        $html = strip_tags($html, self::TAGS_PERMITIDAS);
        $html = (string) preg_replace('/<(\/?)('.implode('|', self::TAGS_PERMITIDAS).')\b[^>]*>/i', '<$1$2>', $html);

        // Escapa texto solto ("<" / "&" literais) preservando as tags permitidas.
        $partes = preg_split('/(<\/?(?:'.implode('|', self::TAGS_PERMITIDAS).')>)/i', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        $saida = '';

        foreach ($partes as $indice => $parte) {
            $saida .= $indice % 2 === 1
                ? strtolower($parte)
                : e(html_entity_decode($parte, ENT_QUOTES | ENT_HTML5, 'UTF-8'), false);
        }

        $saida = (string) preg_replace('/\s+/u', ' ', $saida);

        return trim($saida);
    }

    public static function escaparMenorQueSolto(string $html): string
    {
        return (string) preg_replace('/<(?![a-zA-Z\/!])/', '&lt;', $html);
    }
}

<?php

namespace App\Support\Artigos;

/**
 * Reproduz a exibição do legado Joomla: cada ocorrência literal do rótulo autor-ano de uma
 * referência (ex.: "WHO 2017") vira "<em>WHO 2017 ²⁸</em>", com o número clicável.
 */
class VinculaCitacoesAutorAno
{
    /**
     * @param  array<int, string|null>  $rotulos  número da referência no painel => rótulo
     */
    public function __invoke(string $html, array $rotulos): string
    {
        $rotulos = array_filter($rotulos, fn (?string $rotulo): bool => $rotulo !== null && trim($rotulo) !== '');

        if ($html === '' || $rotulos === []) {
            return $html;
        }

        $numeroPorRotulo = [];

        foreach ($rotulos as $numero => $rotulo) {
            // Prefixo evita que rótulos numéricos virem chaves inteiras.
            $numeroPorRotulo['r'.$rotulo] ??= (int) $numero;
        }

        $alternativas = array_map(fn (string $chave): string => substr($chave, 1), array_keys($numeroPorRotulo));
        // Rótulos mais longos primeiro: "Canals et al. 2017a" antes de um eventual "Canals et al.".
        usort($alternativas, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        $padrao = '/'.implode('|', array_map(fn (string $rotulo): string => preg_quote($rotulo, '/'), $alternativas)).'/u';
        $partes = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($partes as $indice => $parte) {
            if ($parte === '' || $parte[0] === '<') {
                continue;
            }

            $partes[$indice] = (string) preg_replace_callback(
                $padrao,
                fn (array $ocorrencia): string => sprintf(
                    '<em>%1$s <button type="button" class="citacao-ref" data-refs="%2$d" aria-label="Abrir referência %2$d"><sup>%2$d</sup></button></em>',
                    $ocorrencia[0],
                    $numeroPorRotulo['r'.$ocorrencia[0]],
                ),
                $parte,
            );
        }

        return implode('', $partes);
    }
}

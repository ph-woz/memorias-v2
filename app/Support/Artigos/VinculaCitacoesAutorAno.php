<?php

namespace App\Support\Artigos;

/**
 * Reproduz a exibição do legado Joomla: cada ocorrência literal do rótulo autor-ano de uma
 * referência (ex.: "WHO 2017") vira "<em>WHO 2017 ²⁸</em> " (com o espaço final, como no legado), com o número clicável.
 */
class VinculaCitacoesAutorAno
{
    /**
     * Como no legado, os rótulos são aplicados um a um na ordem das referências: se "WHO 1985"
     * vem antes, ele vence "WHO 1985, 2008". Trechos já vinculados não são reprocessados.
     *
     * @param  array<int, string|null>  $rotulos  número da referência => rótulo
     */
    public function __invoke(string $html, array $rotulos): string
    {
        $rotulos = array_filter($rotulos, fn (?string $rotulo): bool => $rotulo !== null && trim($rotulo) !== '');

        if ($html === '' || $rotulos === []) {
            return $html;
        }

        ksort($rotulos);
        $vinculados = [];

        foreach ($rotulos as $numero => $rotulo) {
            $html = $this->substituirForaDasTags($html, $rotulo, function () use ($rotulo, $numero, &$vinculados): string {
                $chave = "\u{E000}".count($vinculados)."\u{E001}";
                $vinculados[$chave] = sprintf(
                    '<em>%1$s <button type="button" class="citacao-ref" data-refs="%2$d" aria-label="Abrir referência %2$d"><sup>%2$d</sup></button></em> ',
                    $rotulo,
                    $numero,
                );

                return $chave;
            });
        }

        return strtr($html, $vinculados);
    }

    /**
     * @param  callable(): string  $substituto
     */
    private function substituirForaDasTags(string $html, string $rotulo, callable $substituto): string
    {
        $partes = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

        foreach ($partes as $indice => $parte) {
            if ($parte === '' || $parte[0] === '<' || ! str_contains($parte, $rotulo)) {
                continue;
            }

            $pedacos = explode($rotulo, $parte);
            $resultado = array_shift($pedacos);

            foreach ($pedacos as $pedaco) {
                $resultado .= $substituto().$pedaco;
            }

            $partes[$indice] = $resultado;
        }

        return implode('', $partes);
    }
}

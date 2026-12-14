<?php

namespace App\Support\Artigos;

class VinculaCitacoesNoConteudo
{
    private const CITACAO_COM_PARENTESES = '/<sup\b[^>]*>\s*(\(\s*\d{1,3}(?:\s*[,\x{2013}\x{2014}-]\s*\d{1,3})*\s*\))\s*<\/sup>/iu';

    /** Com referências cadastradas para filtrar, aceita número de 4 dígitos na lista ("(16,17,1819,20)"), como o legado. */
    private const CITACAO_COM_PARENTESES_ATE_4_DIGITOS = '/<sup\b[^>]*>\s*(\(\s*\d{1,4}(?:\s*[,\x{2013}\x{2014}-]\s*\d{1,4})*\s*\))\s*<\/sup>/iu';

    public function __construct(
        private readonly NormalizarCitacoesNoHtml $normalizarCitacoes = new NormalizarCitacoesNoHtml,
    ) {}

    /**
     * Transforma marcações de citação no HTML do artigo em botões clicáveis
     * que abrem o painel lateral de referências (números 1-based).
     *
     * @param  list<int>|null  $numerosExistentes  quando informado, citações no formato "(n)" só viram link
     *                                             para esses números (como no legado, citação sem referência
     *                                             cadastrada fica como texto)
     * @param  bool  $somenteEntreParenteses  não trata sobrescritos numéricos soltos como citação (artigo do
     *                                        legado que cita por autor-ano, ex.: "³²P" não é a referência 32)
     */
    public function __invoke(string $html, ?array $numerosExistentes = null, bool $somenteEntreParenteses = false): string
    {
        $html = trim($html);

        if ($html === '') {
            return $html;
        }

        // Preserva botões já vinculados para não aninhar <button> ao reprocessar.
        $protegidos = [];
        $html = (string) preg_replace_callback(
            '/<button\b[^>]*\bcitacao-ref\b[^>]*>.*?<\/button>/is',
            function (array $ocorrencia) use (&$protegidos): string {
                $chave = '<!--CITACAO_REF_'.count($protegidos).'-->';
                $protegidos[$chave] = $ocorrencia[0];

                return $chave;
            },
            $html,
        );

        $html = $this->juntarCitacaoPartida($html);

        // Texto que cita no formato "(n)" (legado e importação de PDF): sobrescritos numéricos
        // soltos são expoentes/marcadores (σ⁵⁴, Tyr³⁹⁷, cm²), não citações — como no legado.
        $usaParenteses = $somenteEntreParenteses || preg_match(self::CITACAO_COM_PARENTESES, $html) === 1;

        // Citações já limpas (ex.: conteúdo migrado do legado) mantêm o rótulo literal: "(1)", "(3-5)".
        $html = (string) preg_replace_callback(
            $numerosExistentes === null ? self::CITACAO_COM_PARENTESES : self::CITACAO_COM_PARENTESES_ATE_4_DIGITOS,
            function (array $ocorrencia) use (&$protegidos, $numerosExistentes): string {
                $numeros = $this->numerosDeCitacaoLimpa($ocorrencia[1]);

                if ($numeros === []) {
                    return $ocorrencia[0];
                }

                $chave = '<!--CITACAO_REF_'.count($protegidos).'-->';
                $numeros = $this->somenteExistentes($numeros, $numerosExistentes);
                $rotulo = $this->rotuloComoNoLegado($ocorrencia[0], $ocorrencia[1], $numerosExistentes);

                if ($numeros === []) {
                    // Sem referência cadastrada: o legado mostra o rótulo como texto, sem link.
                    $protegidos[$chave] = '<sup>'.e($rotulo).'</sup>';

                    return $chave;
                }

                $protegidos[$chave] = sprintf(
                    '<button type="button" class="citacao-ref" data-refs="%s" aria-label="Abrir referência %s"><sup>%s</sup></button>',
                    e(implode(',', $numeros)),
                    e($this->formatarRotulo($numeros)),
                    e($rotulo),
                );

                return $chave;
            },
            $html,
        );

        if ($usaParenteses) {
            return str_replace(array_keys($protegidos), array_values($protegidos), $html);
        }

        // Expoentes de notação científica ficam como estão (o normalizador os trataria como citação).
        $html = (string) preg_replace_callback(
            '/<sup\b[^>]*>(.*?)<\/sup>/is',
            function (array $ocorrencia) use ($html, &$protegidos): string {
                if (! $this->ehExpoente(substr($html, max(0, $ocorrencia[0][1] - 12), min(12, $ocorrencia[0][1])), $ocorrencia[1][0])) {
                    return $ocorrencia[0][0];
                }

                $chave = '<!--CITACAO_REF_'.count($protegidos).'-->';
                $protegidos[$chave] = $ocorrencia[0][0];

                return $chave;
            },
            $html,
            flags: PREG_OFFSET_CAPTURE,
        );

        // Garante <sup>(n, m)</sup> limpo antes de virar botão (remove anos/páginas colados).
        $html = $this->normalizarCitacoes->normalizar($html);

        $html = (string) preg_replace_callback(
            '/<sup\b([^>]*)>(.*?)<\/sup>/is',
            function (array $ocorrencia): string {
                $atributos = $ocorrencia[1][0] ?? '';
                $interno = $ocorrencia[2][0] ?? '';

                if (
                    str_contains($atributos, 'citacao-ref')
                    || str_contains($interno, 'citacao-ref')
                ) {
                    return $ocorrencia[0][0];
                }

                $numeros = $this->extrairNumeros($interno);

                if ($numeros === []) {
                    return $ocorrencia[0][0];
                }

                $refs = implode(',', $numeros);
                $rotulo = $this->formatarRotulo($numeros);

                return sprintf(
                    '<button type="button" class="citacao-ref" data-refs="%s" aria-label="Abrir referência %s"><sup>%s</sup></button>',
                    e($refs),
                    e($rotulo),
                    e($rotulo),
                );
            },
            $html,
            flags: PREG_OFFSET_CAPTURE,
        );

        return str_replace(array_keys($protegidos), array_values($protegidos), $html);
    }

    /**
     * Texto da citação como o legado exibe:
     * - lista colada ao </sup> sai com vírgula e espaço: "(1,2,3)" → "(1, 2, 3)";
     * - número com mais de uma referência gravada sai repetido: "(2)" → "(2, 2, 2)";
     * - espaço antes do "(", lista com espaço antes do </sup>, intervalo ("(16-22)") e citação
     *   gravada partida em dois <sup> ficam exatamente como gravados.
     *
     * @param  list<int>|null  $existentes
     */
    private function rotuloComoNoLegado(string $sup, string $citacao, ?array $existentes): string
    {
        $interno = (string) preg_replace('/^<sup\b[^>]*>|<\/sup>$/i', '', $sup);

        if (str_contains($sup, 'data-citacao-partida')) {
            return trim($citacao);
        }

        $nucleo = rtrim($interno);
        $espacoFinal = substr($interno, strlen($nucleo));

        if ($interno !== ltrim($interno)
            || preg_match('/^\(\d+(?:\s*,\s*\d+)*\)$/', $nucleo) !== 1
            || (str_contains($nucleo, ',') && $espacoFinal !== '')) {
            return $interno;
        }

        $quantas = array_count_values($existentes ?? []);
        $numeros = [];

        foreach (preg_split('/\s*,\s*/', trim($nucleo, '()')) ?: [] as $numero) {
            array_push($numeros, ...array_fill(0, max(1, $quantas[(int) $numero] ?? 1), $numero));
        }

        return '('.implode(', ', $numeros).')'.$espacoFinal;
    }

    /**
     * Sobrescrito que é expoente de notação científica ("4.70e-<sup>05</sup>", "10<sup>7</sup>",
     * "×10<sup>-3</sup>") ou número com zero à esquerda não é citação.
     */
    private function ehExpoente(string $antes, string $interno): bool
    {
        $antes = html_entity_decode(strip_tags($antes), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/^\s*[-\x{2212}\x{2013}]?\s*0\d/u', strip_tags($interno)) === 1
            || preg_match('/(?:\d[eE]\s*[-+\x{2212}\x{2013}]?|(?<![\d.,])10)\s*$/u', $antes) === 1;
    }

    /**
     * O legado às vezes parte a citação em vários <sup> adjacentes: "<sup>(</sup><sup>7,13)</sup>",
     * "<sup>(11</sup><sup>)</sup>", "<sup>(1</sup><sup>3)</sup>". Junta quando o conjunto vira "(n)".
     */
    private function juntarCitacaoPartida(string $html): string
    {
        $padrao = '/<sup\b[^>]*>([^<]*)<\/sup>\s*<sup\b[^>]*>([^<]*)<\/sup>/i';

        for ($tentativa = 0; $tentativa < 3; $tentativa++) {
            $antes = $html;
            $html = (string) preg_replace_callback($padrao, function (array $partes): string {
                // Primeiro <sup> já fecha a citação ("(19,20)" seguido de "<sup> </sup>"): o legado não junta.
                if (preg_match('/\)\s*$/', $partes[1]) === 1) {
                    return $partes[0];
                }

                $juntas = $partes[1].$partes[2];

                return preg_match(self::CITACAO_COM_PARENTESES, '<sup>'.$juntas.'</sup>') === 1
                    || preg_match('/^\s*\(\s*[\d,\s\x{2013}\x{2014}-]*$/u', $juntas) === 1
                    ? '<sup data-citacao-partida>'.$juntas.'</sup>'
                    : $partes[0];
            }, $html);

            if ($html === $antes) {
                break;
            }
        }

        return $html;
    }

    /**
     * @param  list<int>  $numeros
     * @param  list<int>|null  $existentes
     * @return list<int>
     */
    private function somenteExistentes(array $numeros, ?array $existentes): array
    {
        if ($existentes === null) {
            return $numeros;
        }

        return array_values(array_intersect($numeros, $existentes));
    }

    /**
     * @return list<int>
     */
    public function extrairNumeros(string $texto): array
    {
        $extraidos = $this->normalizarCitacoes->extrairNumerosCitacao($texto);

        return array_values(array_map(
            static fn (string $n): int => (int) $n,
            $extraidos,
        ));
    }

    /**
     * "(1)", "(6, 7)", "(3-5)" → [1], [6, 7], [3, 4, 5]. Vazio se algo não parecer citação.
     *
     * @return list<int>
     */
    private function numerosDeCitacaoLimpa(string $texto): array
    {
        $numeros = [];

        foreach (explode(',', trim($texto, " \t()")) as $parte) {
            $limites = preg_split('/\s*[\x{2013}\x{2014}-]\s*/u', trim($parte)) ?: [];
            $inicio = (int) ($limites[0] ?? 0);
            $fim = (int) ($limites[count($limites) - 1] ?? 0);

            if (count($limites) > 2 || $inicio < 1 || $fim < $inicio || $fim - $inicio > 50) {
                return [];
            }

            array_push($numeros, ...range($inicio, $fim));
        }

        return array_values(array_unique($numeros));
    }

    /**
     * @param  list<int>  $numeros
     */
    public function formatarRotulo(array $numeros): string
    {
        return implode(', ', $numeros);
    }
}

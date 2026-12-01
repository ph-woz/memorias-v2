<?php

namespace App\Support\Artigos;

/**
 * Corrige metadados da IA quando o PDF mistura cabeçalho editorial com título/resumo
 * e completa lacunas com heurísticas do layout Memórias.
 */
class RefinarMetadadosExtracaoPdf
{
    public function __construct(
        private readonly HeuristicaMetadadosPdfMemorias $heuristica = new HeuristicaMetadadosPdfMemorias,
    ) {}

    /**
     * @param  array<string, mixed>  $metadados
     * @return array<string, mixed>
     */
    public function refinar(string $textoPdf, array $metadados): array
    {
        $tituloHeuristico = $this->extrairTituloDoLayout($textoPdf);
        $tituloIa = trim((string) ($metadados['titulo'] ?? ''));
        $tituloIaRuim = $tituloIa === ''
            || $this->tituloPareceCabecalho($tituloIa)
            || $this->tituloIncluiAutores($tituloIa);

        if ($tituloHeuristico !== null && $tituloIaRuim) {
            $metadados['titulo'] = $tituloHeuristico;
        } elseif ($tituloIa !== '' && $this->tituloPareceCabecalho($tituloIa)) {
            $limpo = $this->limparCabecalhoDoTitulo($tituloIa);

            if ($limpo !== '') {
                $metadados['titulo'] = $limpo;
            }
        }

        $resumo = trim((string) ($metadados['resumo'] ?? ''));

        if ($resumo !== '') {
            $metadados['resumo'] = $this->limparResumo($resumo);
        }

        if (trim((string) ($metadados['resumo'] ?? '')) === '') {
            $resumoHeuristico = $this->extrairResumoDoLayout($textoPdf);

            if ($resumoHeuristico !== null) {
                $metadados['resumo'] = $resumoHeuristico;
            }
        }

        $doi = trim((string) ($metadados['doi'] ?? ''));

        if ($doi !== '') {
            $metadados['doi'] = preg_replace('/\s+/u', '', $doi) ?? $doi;
        }

        return $this->heuristica->completar($textoPdf, $metadados);
    }

    private function tituloPareceCabecalho(string $titulo): bool
    {
        $t = mb_strtolower($titulo);

        return str_contains($t, 'memorias.ioc')
            || str_contains($t, 'mem inst oswaldo')
            || str_contains($t, 'vol.')
            || str_contains($t, '|10')
            || preg_match('/\b(janeiro|rio de janeiro),\s*vol\./iu', $titulo) === 1
            || preg_match('/\breview\b/iu', $titulo) === 1 && mb_strlen($titulo) > 120;
    }

    private function limparCabecalhoDoTitulo(string $titulo): string
    {
        $titulo = preg_replace('/^.*?\breview\b\s*/iu', '', $titulo) ?? $titulo;
        $titulo = preg_replace('/^.*?(online\s*\|\s*\S+\s*)/iu', '', $titulo) ?? $titulo;
        $titulo = preg_replace('/\s+/u', ' ', $titulo) ?? $titulo;

        return trim($titulo);
    }

    private function extrairTituloDoLayout(string $textoPdf): ?string
    {
        $inicio = mb_substr($textoPdf, 0, 3500);
        $fimAutores = '(?=\n\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n]{2,90}\n\s*(?:\d{1,2}|[\/+])(?:\s|\n|$))';

        $tiposComAutores = 'REVIEW|ORIGINAL ARTICLE|ARTICLE|RESEARCH ARTICLE|EDITORIAL|PERSPECTIVE|SHORT COMMUNICATION|COMMENTARY|OPINION|VIEWPOINT|LETTER(?:\s+TO\s+THE\s+EDITOR)?';

        if (preg_match(
            '/\b(?:'.$tiposComAutores.')\b\s+(.+?)'.$fimAutores.'/su',
            $inicio,
            $m,
        ) === 1) {
            $titulo = $this->compactarLinhas($m[1]);

            if (mb_strlen($titulo) >= 20 && ! $this->tituloPareceCabecalho($titulo) && ! $this->tituloIncluiAutores($titulo)) {
                return $titulo;
            }
        }

        // Fallback: linha(s) após cabeçalho Mem Inst..., antes do primeiro autor.
        if (preg_match(
            '/memorias\.ioc[^\n]*\n(?:REVIEW|ORIGINAL ARTICLE|ARTICLE|PERSPECTIVE)?\s*(.+?)'.$fimAutores.'/su',
            $inicio,
            $m,
        ) === 1) {
            $titulo = $this->compactarLinhas($m[1]);
            $titulo = preg_replace('/^(REVIEW|ORIGINAL ARTICLE|ARTICLE|PERSPECTIVE)\b\s*/iu', '', $titulo) ?? $titulo;

            if (mb_strlen($titulo) >= 20 && ! $this->tituloIncluiAutores($titulo)) {
                return trim($titulo);
            }
        }

        // EDITORIAL sem autores no topo: tipo → doi → rótulo → título → prosa.
        return $this->extrairTituloEditorialSemAutores($inicio);
    }

    private function extrairTituloEditorialSemAutores(string $inicio): ?string
    {
        $tipos = 'EDITORIAL|SHORT COMMUNICATION|LETTER(?:\s+TO\s+THE\s+EDITOR)?|PERSPECTIVE|COMMENTARY|OPINION|VIEWPOINT';

        if (preg_match('/\b(?:'.$tipos.')\b\s*(.+)$/isu', $inicio, $m) !== 1) {
            return null;
        }

        $linhasTitulo = [];

        foreach (preg_split('/\R/u', $m[1]) ?: [] as $linha) {
            $linha = trim($linha);

            if ($linha === '') {
                continue;
            }

            if (preg_match('/^doi:\s*\S+/iu', $linha) === 1) {
                continue;
            }

            if (preg_match('/^(?:'.$tipos.')$/iu', $linha) === 1) {
                continue;
            }

            if (mb_strlen($linha) >= 90) {
                break;
            }

            if (
                preg_match('/^(In|The|Although|Despite|This|We|Our|Since|For|To|It)\s+\S+/u', $linha) === 1
                && mb_strlen($linha) >= 40
            ) {
                break;
            }

            if (preg_match('/\|\s*Editor\b|^Corresponding authors?:|^REFERENCES?\b/iu', $linha) === 1) {
                break;
            }

            $linhasTitulo[] = $linha;

            if (count($linhasTitulo) >= 3) {
                break;
            }
        }

        $titulo = $this->compactarLinhas(implode(' ', $linhasTitulo));

        if (mb_strlen($titulo) >= 15 && ! $this->tituloIncluiAutores($titulo) && ! $this->tituloPareceCabecalho($titulo)) {
            return $titulo;
        }

        return null;
    }

    private function tituloIncluiAutores(string $titulo): bool
    {
        if (preg_match('/\b\d{1,2}\s*[\/+]/u', $titulo) === 1) {
            return true;
        }

        return preg_match(
            '/[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+(?:\s+(?:de|da|do|das|dos|del|di|e|y|van|von)?\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+){1,4}\s+\d{1,2}\b/u',
            $titulo,
        ) === 1;
    }

    private function limparResumo(string $resumo): string
    {
        $linhas = preg_split("/\n+/u", $resumo) ?: [$resumo];
        $uteis = [];

        foreach ($linhas as $linha) {
            $linha = trim($linha);

            if ($linha === '') {
                continue;
            }

            if ($this->linhaPareceAfiliacaoOuMarcador($linha)) {
                continue;
            }

            $uteis[] = $linha;
        }

        $texto = trim(implode(' ', $uteis));
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return $texto;
    }

    private function extrairResumoDoLayout(string $textoPdf): ?string
    {
        $inicio = mb_substr($textoPdf, 0, 8000);

        // Após bloco de afiliações (país/instituição), começa o abstract em prosa.
        if (preg_match(
            '/(?:Brasil|Brazil|France|USA|Argentina|Chile|Peru|Mexico|México|Portugal|Spain|España)\s*\n+([A-Z][^.]{40,}(?:\.[^\n]*){2,})/su',
            $inicio,
            $m,
        ) === 1) {
            $candidato = $this->compactarLinhas($m[1]);

            if (mb_strlen($candidato) >= 120) {
                return mb_substr($candidato, 0, 4000);
            }
        }

        return null;
    }

    private function linhaPareceAfiliacaoOuMarcador(string $linha): bool
    {
        if (preg_match('/^\d{1,2}$/u', $linha) === 1) {
            return true;
        }

        if (preg_match('/^(abstract|resumo|summary)\b[:\s]*/iu', $linha) === 1) {
            return true;
        }

        return preg_match(
            '/\b(institut|universit|fundação|fundacao|laborat|faculdade|departamento|college|university|centre|center)\b/iu',
            $linha,
        ) === 1
            && mb_strlen($linha) < 220;
    }

    private function compactarLinhas(string $texto): string
    {
        $texto = preg_replace("/[ \t]*\n[ \t]*/u", ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }
}

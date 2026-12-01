<?php

namespace App\Support\Artigos;

/**
 * Extrai metadados literais do layout típico dos PDFs das Memórias do IOC
 * (cabeçalho editorial → REVIEW → título → autores → afiliações → abstract → Key words → doi → Accepted → corpo).
 */
class HeuristicaMetadadosPdfMemorias
{
    /**
     * Preenche apenas campos vazios/fracos, sem sobrescrever valores literais já válidos.
     *
     * @param  array<string, mixed>  $metadados
     * @return array<string, mixed>
     */
    public function completar(string $textoPdf, array $metadados): array
    {
        $textoPdf = (new SanitizarTextoUtf8)->sanitizar($textoPdf);
        $inicio = mb_substr($textoPdf, 0, 9000);

        $autoresExtraidos = $this->extrairAutores($inicio);

        $tituloAtual = trim((string) ($metadados['titulo'] ?? ''));
        $tituloCorrigido = false;

        if ($this->campoVazio($tituloAtual) || $this->tituloIncluiAutores($tituloAtual)) {
            $titulo = $this->extrairTitulo($inicio);

            if ($titulo !== null) {
                $metadados['titulo'] = $titulo;
                $tituloCorrigido = true;
            } elseif ($tituloAtual !== '' && $autoresExtraidos !== []) {
                $limpo = $this->removerAutoresDoTitulo($tituloAtual, $autoresExtraidos);

                if ($limpo !== '' && $limpo !== $tituloAtual) {
                    $metadados['titulo'] = $limpo;
                    $tituloCorrigido = true;
                }
            }
        } elseif ($autoresExtraidos !== []) {
            $limpo = $this->removerAutoresDoTitulo($tituloAtual, $autoresExtraidos);

            if ($limpo !== $tituloAtual && $limpo !== '') {
                $metadados['titulo'] = $limpo;
                $tituloCorrigido = true;
            }
        }

        if ($this->listaVazia($metadados['autores'] ?? null)) {
            if ($autoresExtraidos !== []) {
                $metadados['autores'] = $autoresExtraidos;
            }
        } elseif ($autoresExtraidos !== [] && $this->autoresSemMarcadores($metadados['autores'])) {
            $metadados['autores'] = $this->fundirMarcadoresAutores($metadados['autores'], $autoresExtraidos);
        }

        if ($this->campoVazio($metadados['endereco_instituicoes'] ?? null)) {
            $instituicoes = $this->extrairInstituicoes($inicio);

            if ($instituicoes !== null) {
                $metadados['endereco_instituicoes'] = $instituicoes;
            }
        }

        if ($this->campoVazio($metadados['resumo'] ?? null)) {
            $resumo = $this->extrairResumo($inicio);

            if ($resumo !== null) {
                $metadados['resumo'] = $resumo;
            }
        }

        if ($this->listaVazia($metadados['palavras_chave'] ?? null)) {
            $keywords = $this->extrairPalavrasChave($inicio);

            if ($keywords !== []) {
                $metadados['palavras_chave'] = $keywords;
            }
        }

        if ($this->campoVazio($metadados['doi'] ?? null) || $this->doiPareceQuebrado((string) ($metadados['doi'] ?? ''))) {
            $doi = $this->extrairDoi($textoPdf);

            if ($doi !== null) {
                $metadados['doi'] = $doi;
            }
        }

        $correspondenteAtual = (string) ($metadados['autor_correspondente'] ?? '');
        if ($this->autorCorrespondenteIncompleto($correspondenteAtual)) {
            $correspondente = $this->extrairAutorCorrespondente($textoPdf);

            if ($correspondente !== null && $this->blocoCorrespondenteMaisCompleto($correspondente, $correspondenteAtual)) {
                $metadados['autor_correspondente'] = $correspondente;
            }
        }

        if ($this->campoVazio($metadados['marcador_inicio_corpo'] ?? null)) {
            $marcador = $this->extrairMarcadorCorpo($textoPdf);

            if ($marcador !== null) {
                $metadados['marcador_inicio_corpo'] = $marcador;
            }
        }

        if ($this->campoVazio($metadados['marcador_inicio_referencias'] ?? null)) {
            $marcadorRefs = $this->extrairMarcadorReferencias($textoPdf);

            if ($marcadorRefs !== null) {
                $metadados['marcador_inicio_referencias'] = $marcadorRefs;
            }
        }

        if (
            ! $this->campoVazio($metadados['titulo'] ?? null)
            && ($tituloCorrigido || $this->campoVazio($metadados['slug'] ?? null))
        ) {
            $metadados['slug'] = str((string) $metadados['titulo'])->slug()->toString();
        }

        if (
            ! $this->campoVazio($metadados['titulo'] ?? null)
            && ($tituloCorrigido || $this->campoVazio($metadados['seo_titulo'] ?? null))
        ) {
            $metadados['seo_titulo'] = (string) $metadados['titulo'];
        }

        if ($this->campoVazio($metadados['seo_descricao'] ?? null) && ! $this->campoVazio($metadados['resumo'] ?? null)) {
            $resumoPlano = trim(html_entity_decode(strip_tags((string) $metadados['resumo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $metadados['seo_descricao'] = mb_substr($resumoPlano, 0, 160);
        }

        if ($this->campoVazio($metadados['seo_palavras_chave'] ?? null) && ! $this->listaVazia($metadados['palavras_chave'] ?? null)) {
            $metadados['seo_palavras_chave'] = implode(', ', $metadados['palavras_chave']);
        }

        return $metadados;
    }

    private function extrairTitulo(string $inicio): ?string
    {
        // Para no primeiro autor: linha de nome seguida de índice de afiliação (1, /, +…).
        $fimAutores = $this->lookaheadInicioAutores();

        $tiposComAutores = 'RESEARCH ARTICLE|ORIGINAL ARTICLE|REVIEW|EDITORIAL|ARTICLE|PERSPECTIVE|SHORT COMMUNICATION|COMMENTARY|OPINION|VIEWPOINT|LETTER(?:\s+TO\s+THE\s+EDITOR)?';

        if (preg_match(
            '/\b(?:'.$tiposComAutores.')\b\s+(.+?)'.$fimAutores.'/su',
            $inicio,
            $m,
        ) === 1) {
            $titulo = $this->compactar($m[1]);

            if (mb_strlen($titulo) >= 20 && ! $this->tituloIncluiAutores($titulo)) {
                return $titulo;
            }
        }

        // EDITORIAL / short pieces: não há autores com índice no topo — título vem após doi/rótulo.
        return $this->extrairTituloSemBlocoAutores($inicio);
    }

    /**
     * Layout EDITORIAL (e similares): tipo → doi → rótulo → título → prosa, sem "Nome\n1".
     */
    private function extrairTituloSemBlocoAutores(string $inicio): ?string
    {
        $tipos = $this->expressaoTiposArtigoCurtos();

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

            if ($this->linhaPareceProsaDeCorpo($linha) || $this->linhaPareceAssinaturaEditorial($linha)) {
                break;
            }

            if (mb_strlen($linha) > 180) {
                break;
            }

            $linhasTitulo[] = $linha;

            if (count($linhasTitulo) >= 3) {
                break;
            }
        }

        $titulo = $this->compactar(implode(' ', $linhasTitulo));

        if (mb_strlen($titulo) >= 15 && ! $this->tituloIncluiAutores($titulo)) {
            return $titulo;
        }

        return null;
    }

    private function expressaoTiposArtigoCurtos(): string
    {
        return 'EDITORIAL|SHORT COMMUNICATION|LETTER(?:\s+TO\s+THE\s+EDITOR)?|PERSPECTIVE|COMMENTARY|OPINION|VIEWPOINT';
    }

    private function linhaPareceProsaDeCorpo(string $linha): bool
    {
        if (mb_strlen($linha) >= 90) {
            return true;
        }

        return preg_match('/^(In|The|Although|Despite|This|We|Our|Since|For|To|It)\s+\S+/u', $linha) === 1
            && mb_strlen($linha) >= 40;
    }

    private function linhaPareceAssinaturaEditorial(string $linha): bool
    {
        return preg_match('/\|\s*Editor\b/iu', $linha) === 1
            || preg_match('/^Corresponding authors?:/iu', $linha) === 1
            || preg_match('/^REFERENCES?\b/u', $linha) === 1;
    }

    /**
     * Lookahead zero-width: início do bloco de autores no layout Memórias
     * (nome em linha própria + marcador 1|/|+ na linha seguinte).
     */
    private function lookaheadInicioAutores(): string
    {
        return '(?=\n\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n]{2,90}\n\s*(?:\d{1,2}|[\/+])(?:\s|\n|$))';
    }

    /**
     * @param  list<array{nome: string, marcadores: ?string}>  $autores
     */
    private function removerAutoresDoTitulo(string $titulo, array $autores): string
    {
        foreach ($autores as $autor) {
            $nome = trim((string) ($autor['nome'] ?? ''));

            if ($nome === '' || mb_strlen($nome) < 5) {
                continue;
            }

            $pos = mb_stripos($titulo, $nome);

            if ($pos !== false && $pos > 15) {
                $titulo = trim(mb_substr($titulo, 0, $pos));
                break;
            }
        }

        $titulo = preg_replace('/\s+\d{1,2}(?:\s*[\/+])*(?:\s*,\s*)?$/u', '', $titulo) ?? $titulo;

        return trim($titulo, " \t\n\r\0\x0B,;");
    }

    private function tituloIncluiAutores(string $titulo): bool
    {
        if (preg_match('/\b\d{1,2}\s*[\/+]/u', $titulo) === 1) {
            return true;
        }

        // "Nome Sobrenome 1 ," ou sequência de nomes com índices no meio do título.
        return preg_match(
            '/[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+(?:\s+(?:de|da|do|das|dos|del|di|e|y|van|von)?\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+){1,4}\s+\d{1,2}\b/u',
            $titulo,
        ) === 1;
    }

    /**
     * @return list<array{nome: string, marcadores: ?string}>
     */
    private function extrairAutores(string $inicio): array
    {
        // Nome próprio (com partículas de/da/do e hífens) numa única linha + índices abaixo.
        // Cobre "Mázala-de-Oliveira" (partícula hifenizada) além de "Smith-Jones".
        $particula = 'de|da|do|das|dos|del|della|di|e|y|van|von|la|le|el';
        $segmentoNome = '[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+';
        $atomo = $segmentoNome.'(?:-(?:(?:'.$particula.')-)?'.$segmentoNome.')*';
        $nome = $atomo.'(?:[ \t]+(?:(?:'.$particula.')[ \t]+)?'.$atomo.'){1,5}';
        $token = '(?:\d{1,2}(?:,\d{1,2})*|[\/+])';
        $lookahead = '(?=\s*(?:,|\n\s*\d{1,2}\s*\n\s*(?:Fundação|Fundacao|Universidade|Institut|Centro|College|University|Departamento|Department|Laborat)))';

        $autores = [];

        if (preg_match_all(
            '/(?:,\s*)?('.$nome.')[ \t]*\n[ \t]*((?:'.$token.')(?:[ \t]*\n[ \t]*'.$token.')*)'.$lookahead.'/u',
            $inicio,
            $matches,
            PREG_SET_ORDER,
        ) > 0) {
            foreach ($matches as $match) {
                $nomeAutor = trim($match[1]);
                $marcadores = $this->compactarMarcadores($match[2]);

                if ($nomeAutor === '' || mb_strlen($nomeAutor) < 5 || str_contains($nomeAutor, "\n")) {
                    continue;
                }

                if (preg_match('/\b(institut|universit|fundação|fundacao|laborat|france|brasil|brazil|region|infection|disease)\b/iu', $nomeAutor) === 1) {
                    continue;
                }

                $autores[$nomeAutor] = [
                    'nome' => $nomeAutor,
                    'marcadores' => $marcadores !== '' ? $marcadores : null,
                ];
            }
        }

        if ($autores !== []) {
            return array_values($autores);
        }

        return $this->extrairAutoresAssinaturaEditorial($inicio);
    }

    /**
     * @return list<array{nome: string, marcadores: ?string}>
     */
    private function extrairAutoresAssinaturaEditorial(string $texto): array
    {
        if (preg_match(
            '/(?:^|\n)\s*([A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n|]{5,80}?)\s*\|\s*Editor(?:\s+in\s+chief)?\b/iu',
            $texto,
            $m,
        ) !== 1) {
            return [];
        }

        $nome = trim(preg_replace('/\s+/u', ' ', $m[1]) ?? $m[1]);

        // Cabeçalho de página ("Adeilton Alves Brandão 2|2") não é assinatura.
        if ($nome === '' || preg_match('/\d\s*$/u', $nome) === 1 || str_contains($nome, '|')) {
            return [];
        }

        return [['nome' => $nome, 'marcadores' => null]];
    }

    private function compactarMarcadores(string $raw): string
    {
        return preg_replace('/\s+/u', '', $raw) ?? $raw;
    }

    /**
     * @param  list<mixed>  $autores
     */
    private function autoresSemMarcadores(array $autores): bool
    {
        foreach ($autores as $autor) {
            if (is_array($autor) && filled($autor['marcadores'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<mixed>  $atuais
     * @param  list<array{nome: string, marcadores: ?string}>  $extraidos
     * @return list<array{nome: string, marcadores: ?string}>
     */
    private function fundirMarcadoresAutores(array $atuais, array $extraidos): array
    {
        $marcadoresPorNome = [];

        foreach ($extraidos as $extraido) {
            $marcadoresPorNome[mb_strtolower($extraido['nome'])] = $extraido['marcadores'];
        }

        $resultado = [];

        foreach ($atuais as $autor) {
            if (is_array($autor)) {
                $nome = trim((string) ($autor['nome'] ?? ''));
                $marcadores = isset($autor['marcadores']) ? trim((string) $autor['marcadores']) : '';
            } else {
                $nome = trim((string) $autor);
                $marcadores = '';
            }

            if ($nome === '') {
                continue;
            }

            $chave = mb_strtolower($nome);

            if ($marcadores === '' && array_key_exists($chave, $marcadoresPorNome)) {
                $marcadores = (string) ($marcadoresPorNome[$chave] ?? '');
            }

            $resultado[] = [
                'nome' => $nome,
                'marcadores' => $marcadores !== '' ? $marcadores : null,
            ];
        }

        return $resultado !== [] ? $resultado : $extraidos;
    }

    private function extrairInstituicoes(string $inicio): ?string
    {
        // Só linhas de afiliação real (1 Fundação…), nunca índices de autor ("1 / +").
        if (preg_match_all(
            '/(?:^|\n)\s*(\d{1,2})\s*\n\s*((?:Fundação|Fundacao|Universidade|Institut[eo]?|Centro|College|University|Departamento|Department|Laborat)[^\n]+(?:\n(?!\s*\d{1,2}\s*(?:\n|\/))[^\n]+)*)/iu',
            $inicio,
            $matches,
            PREG_SET_ORDER,
        ) === 0) {
            return null;
        }

        $linhas = [];

        foreach ($matches as $match) {
            $numero = trim($match[1]);
            $texto = $this->compactar($match[2]);

            if ($texto === '') {
                continue;
            }

            $linhas[] = $numero.' '.$texto;
        }

        if ($linhas === []) {
            return null;
        }

        return implode("\n", $linhas);
    }

    private function extrairResumo(string $inicio): ?string
    {
        // Abstract estruturado do portal atual: BACKGROUND / OBJECTIVES / METHODS / FINDINGS / MAIN CONCLUSIONS.
        if (preg_match(
            '/\bBACKGROUND\b\s*(.+?)(?=\nKey words?:|\nKeywords?:)/isu',
            $inicio,
            $m,
        ) === 1) {
            $candidato = $this->compactar('BACKGROUND '.$m[1]);

            if (preg_match('/\b(OBJECTIVES?|METHODS|FINDINGS|MAIN CONCLUSIONS?)\b/u', $candidato) === 1
                && mb_strlen($candidato) >= 80) {
                return $candidato;
            }
        }

        if (preg_match(
            '/(?:France|Brasil|Brazil|USA|Argentina|Chile|Peru|Mexico|México|Portugal|Spain|España)\s*\n+([A-Z].+?)(?=\nKey words?:|\nKeywords?:)/isu',
            $inicio,
            $m,
        ) === 1) {
            $candidato = $this->compactar($m[1]);

            if (mb_strlen($candidato) >= 80 && ! preg_match('/^(doi:|Financial support)/iu', $candidato)) {
                return $candidato;
            }
        }

        if (preg_match('/\bAbstract[:\s]+(.+?)(?=\nKey words?:|\nKeywords?:)/isu', $inicio, $m) === 1) {
            return $this->compactar($m[1]);
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function extrairPalavrasChave(string $inicio): array
    {
        // Linha do rótulo + continuações que ainda são lista ("foo - bar").
        if (preg_match(
            '/(?:Key words?|Keywords?|Palavras[-\s]?chave)\s*:\s*([^\n]+)((?:\n[^\n]*\s-\s[^\n]*)*)/iu',
            $inicio,
            $m,
        ) !== 1) {
            return [];
        }

        $linha = trim($m[1].($m[2] ?? ''));
        $linha = preg_replace('/\s+/u', ' ', $linha) ?? $linha;
        $linha = rtrim($linha, " \t.;");
        $partes = preg_split('/\s+-\s+/u', $linha) ?: [];

        return array_values(array_filter(
            array_map('trim', $partes),
            static fn (string $p): bool => $p !== '' && mb_strlen($p) <= 120,
        ));
    }

    private function extrairDoi(string $texto): ?string
    {
        // Layout 2 colunas cola a sílaba na label: "foldoi: 10.1590/…" → "fol doi: …".
        $texto = preg_replace('/(\p{Ll}{2,8})(doi:\s*10\.\d{4,}\/)/iu', '$1 $2', $texto) ?? $texto;

        // Captura até o fim da linha (DOI Memórias às vezes vem com espaços: "0 074 - 02760…").
        if (preg_match('/\bdoi:\s*(10\.\d{4,}\/[^\n]+)/iu', $texto, $m) === 1) {
            $doi = preg_replace('/\s+/u', '', $m[1]) ?? $m[1];
            $doi = rtrim($doi, '.;,)/');

            if ($doi !== '' && preg_match('/^10\.\d{4,}\/[A-Za-z0-9.\-\/;()]+$/', $doi) === 1) {
                return $doi;
            }
        }

        // Fallback Memórias: DOI nu no texto (mesmo sem o rótulo "doi:").
        if (preg_match('/\b(10\.1590\/[0-9][0-9.\-]*[0-9])/u', $texto, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    private function extrairAutorCorrespondente(string $texto): ?string
    {
        // Bloco literal editorial: Financial support → ORCID → Received → Accepted.
        if (preg_match(
            '/Financial support:\s*.+?Accepted\s+\d{1,2}\s+\w+\s+\d{4}/isu',
            $texto,
            $m,
        ) === 1) {
            return $this->compactarBlocoCorrespondente($m[0]);
        }

        // Layout moderno (mesmo sem funding): Corresponding author … ORCID … Received … Accepted
        // (pode vir numa linha só com "|" antes do ORCID).
        if (preg_match(
            '/\+?\s*Corresponding authors?:\s*.+?Accepted\s+\d{1,2}\s+\w+\s+\d{4}/isu',
            $texto,
            $m,
        ) === 1) {
            return $this->compactarBlocoCorrespondente($m[0]);
        }

        return null;
    }

    private function compactarBlocoCorrespondente(string $bloco): string
    {
        $bloco = preg_replace('/[ \t]+/u', ' ', $bloco) ?? $bloco;
        // Corta “How to cite…” / “Handling editor…” que às vezes colam após Accepted.
        $bloco = preg_replace('/\s+How to cite:.*/isu', '', $bloco) ?? $bloco;
        $bloco = preg_replace('/\s+Handling editor:.*/isu', '', $bloco) ?? $bloco;

        return trim($bloco);
    }

    private function autorCorrespondenteIncompleto(?string $valor): bool
    {
        if ($this->campoVazio($valor)) {
            return true;
        }

        $texto = $this->textoPlano((string) $valor);

        if ($texto === '') {
            return true;
        }

        // Bloco editorial típico (clássico ou moderno).
        if (preg_match('/Accepted\s+\d/iu', $texto) === 1) {
            if (
                preg_match('/Financial support/iu', $texto) === 1
                || preg_match('/Corresponding authors?/iu', $texto) === 1
                || preg_match('/orcid\.org/iu', $texto) === 1
            ) {
                return false;
            }
        }

        // Só e-mail (com ou sem rótulo Corresponding author).
        if (preg_match(
            '/^(\+?\s*)?(Corresponding authors?:\s*)?[^\s<>]+@[^\s<>]+\.[^\s<>]+$/iu',
            $texto,
        ) === 1) {
            return true;
        }

        // Trecho curto sem marcadores do bloco editorial.
        return mb_strlen($texto) < 80
            && preg_match('/Financial support|Received\b|Accepted\b|orcid\.org/iu', $texto) !== 1;
    }

    private function blocoCorrespondenteMaisCompleto(string $candidato, string $atual): bool
    {
        if ($this->campoVazio($atual)) {
            return true;
        }

        $candidatoPlano = $this->textoPlano($candidato);
        $atualPlano = $this->textoPlano($atual);

        if ($this->autorCorrespondenteIncompleto($atual) && ! $this->autorCorrespondenteIncompleto($candidato)) {
            return true;
        }

        return mb_strlen($candidatoPlano) > mb_strlen($atualPlano) + 20;
    }

    private function textoPlano(string $htmlOuTexto): string
    {
        $texto = html_entity_decode(strip_tags($htmlOuTexto), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }

    private function extrairMarcadorCorpo(string $texto): ?string
    {
        // Layout clássico do portal: corpo editorial completo após Accepted.
        // Em EDITORIAL o Accepted fica no rodapé (antes de REFERENCES) — não usar.
        if (preg_match('/Accepted\s+\d{1,2}\s+\w+\s+\d{4}\s*(.+)/isu', $texto, $m) === 1) {
            $depois = $this->compactar($m[1]);

            if (
                preg_match('/^(How to cite|Handling editor|REFERENCES?|REFER[EÊ]NCIAS?|BIBLIOGRAPHY|BIBLIOGRAFIA)\b/iu', $depois) !== 1
            ) {
                $marcador = $this->janelaMarcador($depois);

                if ($marcador !== null) {
                    return $marcador;
                }
            }
        }

        // Layout atual: prosa começa imediatamente após Key words.
        if (preg_match('/(?:Key words?|Keywords?)\s*:[^\n]+\s*(.+)/isu', $texto, $m) === 1) {
            $depois = $this->compactar($m[1]);

            if (preg_match('/^(doi\s*:|Financial support|Received\b|Accepted\b|How to cite|Handling editor)/iu', $depois) !== 1) {
                return $this->janelaMarcador($depois);
            }
        }

        // EDITORIAL: prosa começa logo após o título.
        $titulo = $this->extrairTitulo(mb_substr($texto, 0, 9000));

        if ($titulo !== null) {
            $pos = mb_stripos($texto, $titulo);

            if ($pos !== false) {
                $depois = ltrim(mb_substr($texto, $pos + mb_strlen($titulo)));

                if ($depois !== '' && $this->linhaPareceProsaDeCorpo(mb_substr($depois, 0, 120))) {
                    return $this->janelaMarcador($this->compactar($depois));
                }
            }
        }

        return null;
    }

    private function janelaMarcador(string $depois): ?string
    {
        $palavras = preg_split('/\s+/u', $depois) ?: [];
        $marcador = trim(implode(' ', array_slice($palavras, 0, 12)));

        return mb_strlen($marcador) >= 24 ? $marcador : null;
    }

    private function doiPareceQuebrado(string $doi): bool
    {
        $limpo = preg_replace('/\s+/u', '', $doi) ?? $doi;

        return $limpo === ''
            || preg_match('/^10\.\d{4,}\/\S+$/u', $limpo) !== 1
            || str_contains($doi, ' ');
    }

    private function campoVazio(mixed $valor): bool
    {
        return trim((string) ($valor ?? '')) === '';
    }

    private function listaVazia(mixed $valor): bool
    {
        if (! is_array($valor)) {
            return true;
        }

        foreach ($valor as $item) {
            if (is_array($item)) {
                if (trim((string) ($item['nome'] ?? '')) !== '') {
                    return false;
                }

                continue;
            }

            if (trim((string) $item) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Cabeçalho de seção BIBLIOGRÁFICA do PDF (caixa alta), nunca a palavra
     * comum "references"/"reference" no meio do artigo ou legenda de figura.
     */
    private function extrairMarcadorReferencias(string $textoPdf): ?string
    {
        if (preg_match_all(
            '/(?:^|\n)\s*(REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)\s*(?:\R|$)/u',
            $textoPdf,
            $matches,
            PREG_OFFSET_CAPTURE,
        ) === 0) {
            return null;
        }

        foreach ($matches[1] as $idx => [$titulo, $bytePos]) {
            $apos = mb_strlen(substr($textoPdf, 0, $bytePos));
            $janela = mb_substr($textoPdf, $apos, 500);

            if (preg_match('/^(?:REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)\s*\R+\s*1\.\s+\p{L}/u', $janela) === 1) {
                return $titulo;
            }
        }

        // Fallback: último cabeçalho tipográfico em caixa alta (seção final).
        $ultimo = $matches[1][array_key_last($matches[1])][0] ?? null;

        return is_string($ultimo) && $ultimo !== '' ? $ultimo : null;
    }

    private function compactar(string $texto): string
    {
        $texto = preg_replace('/(\p{L})-\s+(\p{Ll})/u', '$1$2', $texto) ?? $texto;
        $texto = preg_replace("/[ \t]*\n[ \t]*/u", ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }
}

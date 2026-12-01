<?php

namespace App\Support\Artigos;

use RuntimeException;

class MontarArtigoLiteralDoPdf
{
    public function __construct(
        private readonly ValidarFidelidadeExtracaoPdf $validador = new ValidarFidelidadeExtracaoPdf,
    ) {}

    /**
     * @param  array<string, mixed>  $metadados
     * @return array<string, mixed>
     */
    public function montar(string $textoPdf, array $metadados): array
    {
        $textoPdf = trim((new SanitizarTextoUtf8)->sanitizar($textoPdf));

        if (mb_strlen($textoPdf) < 500) {
            throw new RuntimeException(
                'O PDF não possui texto extraível suficiente para importação literal. Use um PDF com texto selecionável (não apenas imagem).'
            );
        }

        $metadados = $this->ancorarCamposLiterais($textoPdf, $metadados);
        $metadados = $this->descartarItensNaoLiterais($textoPdf, $metadados);
        $this->validador->validar($textoPdf, $metadados);

        $inicioCorpo = trim((string) ($metadados['marcador_inicio_corpo'] ?? ''));
        $inicioRefs = trim((string) ($metadados['marcador_inicio_referencias'] ?? ''));

        $posCorpo = $inicioCorpo !== '' ? $this->encontrarPosicao($textoPdf, $inicioCorpo) : null;
        $posRefs = $inicioRefs !== '' ? $this->encontrarPosicao($textoPdf, $inicioRefs) : null;

        // Portal/PDF Memórias: corpo começa após Key words (layout atual) ou após Accepted
        // (layout clássico). A IA costuma apontar para o meio do artigo — sobrescrevemos.
        $posCorpo = $this->resolverInicioCorpoEditorial($textoPdf, $posCorpo, $metadados);

        if ($posCorpo === null) {
            throw new RuntimeException('Não foi possível localizar o início do corpo do artigo no texto do PDF.');
        }

        if ($posRefs !== null && $posRefs <= $posCorpo) {
            $posRefs = null;
        }

        if ($posRefs === null) {
            $posRefs = $this->inferirInicioReferencias($textoPdf, $posCorpo);
        }

        $trechoCorpo = $posRefs !== null
            ? mb_substr($textoPdf, $posCorpo, $posRefs - $posCorpo)
            : mb_substr($textoPdf, $posCorpo);

        $trechoRefs = $posRefs !== null
            ? mb_substr($textoPdf, $posRefs)
            : '';

        $trechoCorpo = $this->removerCabecalhosDePagina(trim($trechoCorpo));
        $trechoCorpo = $this->fundirFragmentoDeColuna($textoPdf, $trechoCorpo);
        $trechoCorpo = $this->removerBlocosLateraisIntercalados($trechoCorpo);
        $trechoCorpo = $this->removerAssinaturaEditorialDoCorpo($trechoCorpo);
        $trechoCorpo = $this->costurarFrasePartidaPorTabela($trechoCorpo);
        $trechoCorpo = $this->normalizarCitacoesDoPdf($trechoCorpo);
        $metadados['conteudo_html'] = $this->textoParaHtmlLiteral($trechoCorpo);
        $metadados['referencias'] = $this->referenciasLiterais(trim($trechoRefs));

        if (trim(strip_tags($metadados['conteudo_html'])) === '') {
            throw new RuntimeException('O conteúdo literal do artigo ficou vazio após o fatiamento do PDF.');
        }

        $this->rejeitarArtefatosDePaginaNoCorpo((string) $metadados['conteudo_html']);

        return $metadados;
    }

    /**
     * Substitui campos da IA pelos trechos literais encontrados no PDF
     * (corrige pequenas divergências de espaços/hifenização da extração).
     *
     * @param  array<string, mixed>  $metadados
     * @return array<string, mixed>
     */
    private function ancorarCamposLiterais(string $textoPdf, array $metadados): array
    {
        foreach (['titulo', 'resumo'] as $campo) {
            $valor = trim((string) ($metadados[$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            $ancora = $this->ancorarTrecho($textoPdf, $valor);

            if ($ancora !== null) {
                $metadados[$campo] = $ancora;
            }
        }

        // Campos compostos (várias linhas): o bloco inteiro precisa existir no PDF.
        // Afiliações em layout multi-coluna às vezes saem fora de ordem na extração —
        // nesse caso mantemos só as linhas que aparecem literalmente.
        foreach (['endereco_instituicoes', 'autor_correspondente'] as $campo) {
            $valor = trim((string) ($metadados[$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            $literal = $this->validador->localizarTrechoLiteral($textoPdf, $valor);

            if ($literal !== null) {
                $metadados[$campo] = $this->compactarEspacosPreservandoTexto($literal);

                continue;
            }

            if ($campo === 'endereco_instituicoes') {
                $metadados[$campo] = $this->ancorarLinhasLiteraisDeEndereco($textoPdf, $valor);

                continue;
            }

            $metadados[$campo] = '';
        }

        foreach (['autores', 'palavras_chave', 'areas_tematicas'] as $lista) {
            $itens = $metadados[$lista] ?? [];

            if (! is_array($itens)) {
                continue;
            }

            $ancorados = [];

            foreach ($itens as $item) {
                if ($lista === 'autores' && is_array($item)) {
                    $nome = trim((string) ($item['nome'] ?? ''));

                    if ($nome === '') {
                        continue;
                    }

                    $ancora = $this->ancorarTrecho($textoPdf, $nome);
                    $marcadores = isset($item['marcadores']) ? trim((string) $item['marcadores']) : '';

                    $ancorados[] = [
                        'nome' => $ancora ?? $nome,
                        'marcadores' => $marcadores !== '' ? $marcadores : null,
                    ];

                    continue;
                }

                $valor = trim((string) $item);

                if ($valor === '') {
                    continue;
                }

                $ancora = $this->ancorarTrecho($textoPdf, $valor);
                $ancorados[] = $ancora ?? $valor;
            }

            $metadados[$lista] = $ancorados;
        }

        $marcadorCorpo = trim((string) ($metadados['marcador_inicio_corpo'] ?? ''));
        $ancoraCorpo = $marcadorCorpo !== '' ? $this->ancorarTrecho($textoPdf, $marcadorCorpo) : null;

        if ($ancoraCorpo === null) {
            $pos = $this->inferirInicioCorpo($textoPdf, $metadados);

            if ($pos !== null) {
                $ancoraCorpo = trim(mb_substr($textoPdf, $pos, 80));
            }
        }

        $metadados['marcador_inicio_corpo'] = $ancoraCorpo ?? '';

        $posCorpoParaRefs = $ancoraCorpo !== null && $ancoraCorpo !== ''
            ? $this->encontrarPosicao($textoPdf, $ancoraCorpo)
            : 0;
        $posRefs = $this->inferirInicioReferencias($textoPdf, $posCorpoParaRefs ?? 0);
        $metadados['marcador_inicio_referencias'] = $posRefs !== null
            ? $this->tituloSecaoReferenciasEm($textoPdf, $posRefs)
            : '';

        return $metadados;
    }

    private function tituloSecaoReferenciasEm(string $textoPdf, int $pos): string
    {
        $janela = trim(mb_substr($textoPdf, $pos, 40));

        if (preg_match(
            '/^(REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)\b/u',
            $janela,
            $m,
        ) === 1) {
            return $m[1];
        }

        return 'REFERENCES';
    }

    private function ancorarTrecho(string $textoPdf, string $trecho): ?string
    {
        $trecho = trim($trecho);

        if ($trecho === '') {
            return null;
        }

        $literal = $this->validador->localizarTrechoLiteral($textoPdf, $trecho);

        if ($literal !== null) {
            return $this->compactarEspacosPreservandoTexto($literal);
        }

        // Encurta progressivamente o marcador até achar um trecho literal.
        $candidato = $trecho;

        while (mb_strlen($candidato) >= 24) {
            $candidato = trim(mb_substr($candidato, 0, (int) floor(mb_strlen($candidato) * 0.75)));

            if ($candidato === '') {
                break;
            }

            $literal = $this->validador->localizarTrechoLiteral($textoPdf, $candidato);

            if ($literal !== null) {
                return $this->compactarEspacosPreservandoTexto($literal);
            }
        }

        // Última tentativa: primeiras 8–12 palavras.
        $palavras = preg_split('/\s+/u', $trecho) ?: [];

        for ($n = min(12, count($palavras)); $n >= 5; $n--) {
            $janela = implode(' ', array_slice($palavras, 0, $n));
            $literal = $this->validador->localizarTrechoLiteral($textoPdf, $janela);

            if ($literal !== null) {
                return $this->compactarEspacosPreservandoTexto($literal);
            }
        }

        return null;
    }

    /**
     * Remove itens de lista inventados pela IA (ex.: áreas temáticas ausentes no PDF).
     *
     * @param  array<string, mixed>  $metadados
     * @return array<string, mixed>
     */
    private function descartarItensNaoLiterais(string $textoPdf, array $metadados): array
    {
        foreach (['autores', 'palavras_chave', 'areas_tematicas'] as $lista) {
            $itens = $metadados[$lista] ?? null;

            if (! is_array($itens)) {
                continue;
            }

            $validos = [];

            foreach ($itens as $item) {
                if ($lista === 'autores' && is_array($item)) {
                    $nome = trim((string) ($item['nome'] ?? ''));

                    if ($nome === '') {
                        continue;
                    }

                    if ($this->validador->localizarTrechoLiteral($textoPdf, $nome) !== null) {
                        $marcadores = isset($item['marcadores']) ? trim((string) $item['marcadores']) : '';
                        $validos[] = [
                            'nome' => $nome,
                            'marcadores' => $marcadores !== '' ? $marcadores : null,
                        ];
                    }

                    continue;
                }

                $valor = trim((string) $item);

                if ($valor === '') {
                    continue;
                }

                if ($this->validador->localizarTrechoLiteral($textoPdf, $valor) !== null) {
                    $validos[] = $valor;
                }
            }

            $metadados[$lista] = $validos;
        }

        $doi = trim((string) ($metadados['doi'] ?? ''));

        if ($doi !== '') {
            $doiCompacto = preg_replace('/\s+/u', '', $doi) ?? $doi;
            $fonteCompacta = preg_replace('/\s+/u', '', $textoPdf) ?? $textoPdf;

            if ($doiCompacto === '' || ! str_contains(mb_strtolower($fonteCompacta), mb_strtolower($doiCompacto))) {
                $metadados['doi'] = '';
            }
        }

        foreach (['endereco_instituicoes', 'autor_correspondente'] as $campo) {
            $valor = trim((string) ($metadados[$campo] ?? ''));

            if ($valor === '') {
                continue;
            }

            if ($this->validador->localizarTrechoLiteral($textoPdf, $valor) === null) {
                $metadados[$campo] = $campo === 'endereco_instituicoes'
                    ? $this->ancorarLinhasLiteraisDeEndereco($textoPdf, $valor)
                    : '';
            }
        }

        return $metadados;
    }

    /**
     * Mantém apenas linhas de afiliação que existem literalmente no PDF (ordem do PDF).
     */
    private function ancorarLinhasLiteraisDeEndereco(string $textoPdf, string $valor): string
    {
        $linhas = preg_split('/\R+/u', $valor) ?: [];
        $literais = [];

        foreach ($linhas as $linha) {
            $linha = trim($linha);

            if ($linha === '') {
                continue;
            }

            $literal = $this->validador->localizarTrechoLiteral($textoPdf, $linha);

            if ($literal === null) {
                // Tenta sem o número inicial da afiliação ("1 Fundação…" → "Fundação…").
                $semNumero = trim(preg_replace('/^\d{1,2}\s+/u', '', $linha) ?? $linha);

                if ($semNumero !== '' && $semNumero !== $linha) {
                    $literal = $this->validador->localizarTrechoLiteral($textoPdf, $semNumero);
                }
            }

            if ($literal === null) {
                continue;
            }

            $literais[] = $this->compactarEspacosPreservandoTexto($literal);
        }

        if ($literais === []) {
            return '';
        }

        // Se o conjunto concatenado ainda não for contíguo no PDF, fica só a 1ª linha literal.
        $junto = implode("\n", $literais);

        if ($this->validador->localizarTrechoLiteral($textoPdf, $junto) !== null) {
            return $junto;
        }

        $acumulado = '';

        foreach ($literais as $linha) {
            $candidato = $acumulado === '' ? $linha : $acumulado."\n".$linha;

            if ($this->validador->localizarTrechoLiteral($textoPdf, $candidato) === null) {
                break;
            }

            $acumulado = $candidato;
        }

        return $acumulado;
    }

    private function compactarEspacosPreservandoTexto(string $texto): string
    {
        $texto = $this->desifenizarTipografico($texto);
        $texto = preg_replace("/[ \t]*\n[ \t]*/u", ' ', $texto) ?? $texto;
        $texto = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim($texto);
    }

    /**
     * Une hifenização tipográfica de PDF ("Cha- gas" / "Cha-\ngas" → "Chagas"),
     * sem alterar hífens lexicais como "laboratory-bred".
     */
    private function desifenizarTipografico(string $texto): string
    {
        // Soft hyphen e hifenização tipográfica de PDF.
        $texto = str_replace(["\u{00AD}", "\xC2\xAD"], '', $texto);
        // Sílabas partidas: "Cha-\ngas" / "Cha- gas" → "Chagas".
        $texto = preg_replace('/(\p{L})[\-\x{2010}\x{2011}]\R(\p{Ll})/u', '$1$2', $texto) ?? $texto;
        $texto = preg_replace('/(\p{L})[\-\x{2010}\x{2011}]\s+(\p{Ll})/u', '$1$2', $texto) ?? $texto;
        // Nomes hifenizados partidos: "Parra-\nHenao" → "Parra-Henao".
        $texto = preg_replace('/(\p{L})[\-\x{2010}\x{2011}]\R(\p{Lu})/u', '$1-$2', $texto) ?? $texto;

        return preg_replace('/(\p{L})[\-\x{2010}\x{2011}]\s+(\p{Lu})/u', '$1-$2', $texto) ?? $texto;
    }

    /**
     * @param  array<string, mixed>  $metadados
     */
    private function resolverInicioCorpoEditorial(string $textoPdf, ?int $posMarcador, array $metadados): ?int
    {
        $posAccepted = $this->posicaoAposAccepted($textoPdf);
        $posKeywords = $this->posicaoAposPalavrasChave($textoPdf);

        // Layout clássico: corpo editorial recomeça após "Accepted …".
        // Em layout 2 colunas o Accepted fica na lateral NO MEIO do parágrafo
        // (ex.: "fol-" | sidebar | "lowed by") — aí a continuação vem em minúscula
        // e o início real está após Key words.
        if ($posAccepted !== null && ! $this->textoPareceContinuacaoDeColuna(mb_substr($textoPdf, $posAccepted))) {
            return $posAccepted;
        }

        // Layout atual / coluna partida: prosa começa logo após Key words.
        if ($posKeywords !== null) {
            return $posKeywords;
        }

        if ($posAccepted !== null) {
            return $posAccepted;
        }

        if ($posMarcador !== null) {
            return $posMarcador;
        }

        return $this->inferirInicioCorpo($textoPdf, $metadados);
    }

    private function textoPareceContinuacaoDeColuna(string $texto): bool
    {
        $texto = ltrim($texto);

        if ($texto === '') {
            return false;
        }

        // Continuação de palavra/frase após a barra lateral: "lowed by…", "tion of…".
        return preg_match('/^[a-zà-ý]/u', $texto) === 1;
    }

    private function posicaoAposPalavrasChave(string $textoPdf): ?int
    {
        if (preg_match(
            '/(?:Key words?|Keywords?|Palavras[-\s]?chave)\s*:\s*[^\n]+/iu',
            $textoPdf,
            $m,
            PREG_OFFSET_CAPTURE,
        ) !== 1) {
            return null;
        }

        $fim = (int) $m[0][1] + strlen($m[0][0]);
        $pos = $this->offsetBytesParaMb($textoPdf, $fim);
        $depois = ltrim(mb_substr($textoPdf, $pos));

        if ($depois === '') {
            return null;
        }

        // Layout clássico: após keywords ainda vêm doi / financial / Accepted.
        if (preg_match('/^(doi\s*:|Financial support|Received\b|Accepted\b|How to cite|Handling editor|\+\s*Corresponding)/iu', $depois) === 1) {
            return null;
        }

        // Precisa parecer prosa editorial, não metadado solto.
        if (mb_strlen($depois) < 40) {
            return null;
        }

        return $pos;
    }

    private function posicaoAposAccepted(string $textoPdf): ?int
    {
        if (preg_match('/Accepted\s+\d{1,2}\s+\w+\s+\d{4}\s*/iu', $textoPdf, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $fimAccepted = (int) $m[0][1] + strlen($m[0][0]);
        $depois = ltrim(substr($textoPdf, $fimAccepted));

        // Coluna lateral moderna: depois de Accepted vem "How to cite" / editor.
        if ($depois !== '' && preg_match('/^(How to cite|Handling editor|License\b|This is an Open Access)/iu', $depois) === 1) {
            return null;
        }

        // EDITORIAL: Accepted fica no rodapé, imediatamente antes de REFERENCES.
        if ($depois !== '' && preg_match(
            '/^(REFERENCES?|REFER[EÊ]NCIAS?|BIBLIOGRAPHY|BIBLIOGRAFIA)\b/u',
            $depois,
        ) === 1) {
            return null;
        }

        return $this->offsetBytesParaMb($textoPdf, $fimAccepted);
    }

    private function removerBlocosLateraisIntercalados(string $texto): string
    {
        // Extrator cola o DOI na sílaba partida: "foldoi: 10.1590/…" → "fol doi: …".
        $texto = preg_replace('/(\p{Ll}{2,8})(doi:\s*10\.\d{4,}\/)/iu', '$1 $2', $texto) ?? $texto;

        // Coluna partida no meio da palavra: "fol-" + sidebar + "lowed" → "followed".
        $texto = preg_replace(
            '/(\p{L}+)-?\s*(?:doi:\s*10\.\d{4,}\/[^\n]+\s*)?(?:Financial support:.*?Accepted\s+\d{1,2}\s+\w+\s+\d{4})\s*(\p{Ll}+)/isu',
            '$1$2',
            $texto,
        ) ?? $texto;

        // Extratores PDF misturam a coluna lateral (doi, support, how to cite) no corpo.
        $texto = preg_replace('/\n?\s*doi:\s*10\.\d{4,}\/[^\n]+/iu', "\n", $texto) ?? $texto;
        // Fragmentos de DOI quebrados pelo layout (ex.: "0 074 - 02760210 015").
        $texto = preg_replace('/\b10\.1590\/\s*[0-9\s\-]+/iu', ' ', $texto) ?? $texto;
        $texto = preg_replace('/(?<=\s)0?\s*\d{0,3}\s*074\s*-\s*02760\d+(?:\s+\d{3})?(?=\s)/u', ' ', $texto) ?? $texto;
        $texto = preg_replace(
            '/Financial support:.*?Accepted\s+\d{1,2}\s+\w+\s+\d{4}/isu',
            ' ',
            $texto,
        ) ?? $texto;
        $texto = preg_replace(
            '/\+?\s*Corresponding authors?:\s*[^\n]*/iu',
            ' ',
            $texto,
        ) ?? $texto;
        $texto = preg_replace(
            '/How to cite:.*?Handling editor:[^\n]*/isu',
            ' ',
            $texto,
        ) ?? $texto;
        $texto = preg_replace('/https?:\/\/orcid\.org\/\S+/iu', ' ', $texto) ?? $texto;
        $texto = preg_replace('/Received\s+\d{1,2}\s+\w+\s+\d{4}/iu', ' ', $texto) ?? $texto;
        $texto = preg_replace('/Accepted\s+\d{1,2}\s+\w+\s+\d{4}/iu', ' ', $texto) ?? $texto;

        return trim(preg_replace('/[ ]{2,}/u', ' ', $texto) ?? $texto);
    }

    /**
     * Rodapé EDITORIAL do PDF: "Nome | Editor in chief" + afiliação + corresponding/ORCID.
     * Já aparece no cabeçalho do artigo publicado — não deve repetir no corpo.
     */
    private function removerAssinaturaEditorialDoCorpo(string $texto): string
    {
        $texto = preg_replace(
            '/(?:(?<=[.!?…"”])\s+|(?:^|\n)\s*)[A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n|]{3,90}\|\s*Editor(?:\s+in\s+chief)?\b[\s\S]*$/iu',
            "\n",
            $texto,
        ) ?? $texto;

        // Residual colado sem quebras: "...communication! Nome | Editor in chief Fundação..."
        $texto = preg_replace(
            '/\s+[A-ZÁÉÍÓÚÂÊÔÃÕÇ][A-Za-zÁÉÍÓÚÂÊÔÃÕÇáéíóúâêôãõç? \-]{3,80}\|\s*Editor(?:\s+in\s+chief)?\b.{0,400}$/iu',
            '',
            $texto,
        ) ?? $texto;

        return trim(preg_replace('/[ ]{2,}/u', ' ', $texto) ?? $texto);
    }

    /**
     * No layout clássico das Memórias, o extrator PDF joga a coluna direita
     * entre Key words e o bloco lateral (doi/Accepted). Reinsere esse fragmento
     * no ponto em que a coluna esquerda foi cortada (antes do cabeçalho N|M).
     */
    private function fundirFragmentoDeColuna(string $textoPdf, string $trechoCorpo): string
    {
        $fragmento = $this->extrairFragmentoEntreKeywordsESidebar($textoPdf);

        if ($fragmento === null) {
            return $trechoCorpo;
        }

        $fragCompacto = trim(preg_replace('/\s+/u', ' ', $fragmento) ?? $fragmento);
        $corpoCompacto = preg_replace('/\s+/u', ' ', $trechoCorpo) ?? $trechoCorpo;

        if (mb_strlen($fragCompacto) < 80) {
            return $trechoCorpo;
        }

        $ancora = mb_substr($fragCompacto, 0, 48);

        if ($ancora !== '' && mb_stripos($corpoCompacto, $ancora) !== false) {
            return $trechoCorpo;
        }

        // Padrão Memórias 2 colunas: "...evolutionary\nAutor et al. 2|11\ninto physical..."
        // → "...evolutionary {coluna direita} into physical..."
        $corte = $this->localizarCorteDeColunaPorCabecalho($textoPdf);

        if ($corte !== null) {
            $fundido = $this->inserirFragmentoNoCorte($trechoCorpo, $fragCompacto, $corte['antes'], $corte['depois']);

            if ($fundido !== null) {
                return $fundido;
            }
        }

        // Costura legada: "Chile, in the last years".
        if (preg_match(
            '/\b([A-Z][a-z]+),\s+((?:in|of|to|for|with|by|on|at)\s+the\b)/u',
            $trechoCorpo,
            $m,
            PREG_OFFSET_CAPTURE,
        ) !== 1) {
            return $trechoCorpo;
        }

        $offsetContinuacao = (int) $m[2][1];

        if ($offsetContinuacao > 2200) {
            return $trechoCorpo;
        }

        $antes = substr($trechoCorpo, 0, $offsetContinuacao);
        $depois = substr($trechoCorpo, $offsetContinuacao);

        return rtrim($antes).' '.$fragCompacto.' '.$depois;
    }

    /**
     * @return array{antes: string, depois: string}|null
     */
    private function localizarCorteDeColunaPorCabecalho(string $textoPdf): ?array
    {
        // "...evolutionary\nYuri Chaves Martins et al. 2|11\ninto physical..."
        if (preg_match(
            '/\b(\p{Ll}{3,})\s*\R\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n]{2,90}?\s+et al\.\s+\d+\|\d+\s*\R\s*(\p{Ll}[^\n]{8,100})/u',
            $textoPdf,
            $m,
        ) === 1) {
            return ['antes' => $m[1], 'depois' => trim($m[2])];
        }

        // Sem "et al.": "...Brandão 2|2\nAction (b)..."
        if (preg_match(
            '/\b(\p{Ll}{3,})\s*\R\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ][^\n]{2,90}?\s+\d+\|\d+\s*\R\s*(\p{Ll}[^\n]{8,100})/u',
            $textoPdf,
            $m,
        ) === 1) {
            return ['antes' => $m[1], 'depois' => trim($m[2])];
        }

        return null;
    }

    private function inserirFragmentoNoCorte(
        string $trechoCorpo,
        string $fragCompacto,
        string $antes,
        string $depois,
    ): ?string {
        foreach ([48, 32, 24, 16] as $tamanhoAncora) {
            $ancoraDepois = mb_substr($depois, 0, $tamanhoAncora);
            $substituido = preg_replace(
                '/\b'.preg_quote($antes, '/').'\s+'.preg_quote($ancoraDepois, '/').'/u',
                $antes.' '.$fragCompacto.' '.$ancoraDepois,
                $trechoCorpo,
                1,
                $count,
            );

            if (is_string($substituido) && $count === 1) {
                return $substituido;
            }
        }

        return null;
    }

    private function extrairFragmentoEntreKeywordsESidebar(string $textoPdf): ?string
    {
        if (preg_match(
            '/(?:Key words?|Keywords?)\s*:[^\n]+\s*(.+?)(?=\n\s*doi\s*:|\n\s*Financial support|\n\s*Received\b|\n\s*Accepted\b)/isu',
            $textoPdf,
            $m,
        ) !== 1) {
            return null;
        }

        $fragmento = trim($m[1]);

        if ($fragmento === '' || preg_match('/^(doi\s*:|Financial support|Received\b|Accepted\b)/iu', $fragmento) === 1) {
            return null;
        }

        // Layout moderno: o que vem após Key words JÁ é o início do corpo.
        if ($this->posicaoAposAccepted($textoPdf) === null) {
            return null;
        }

        return $fragmento;
    }

    /**
     * No PDF das Memórias, citações frequentemente caem sozinhas na linha.
     * Se a linha seguinte começa na margem (sem espaço) com maiúscula, é novo parágrafo:
     * "infection.\n(1)\nAmazonia" → "infection.(1)\n\nAmazonia".
     * Se há espaço ("Brazil.\n(2)\n Manaus"), a prosa continua no mesmo parágrafo.
     */
    private function normalizarCitacoesDoPdf(string $texto): string
    {
        $texto = preg_replace(
            '/([^\s(\[]|[.!?])\s*\R\((\d+(?:\s*,\s*\d+)*)\)\s*\R(?=[A-ZÁÉÍÓÚÂÊÔÃÕ“"])/u',
            "$1($2)\n\n",
            $texto,
        ) ?? $texto;

        $texto = preg_replace(
            '/([^\s(\[]|[.!?])\s*\R\((\d+(?:\s*,\s*\d+)*)\)\s*\R(\s+)(?=[A-ZÁÉÍÓÚÂÊÔÃÕ“"])/u',
            '$1($2)$3',
            $texto,
        ) ?? $texto;

        $texto = preg_replace(
            '/([^\s(\[]|[.!?])\s*\R\((\d+(?:\s*,\s*\d+)*)\)\s*(?=\R|[A-ZÁÉÍÓÚÂÊÔÃÕ“"])/u',
            '$1($2) ',
            $texto,
        ) ?? $texto;

        $texto = preg_replace(
            '/([^\s(\[])\s+\((\d+(?:\s*,\s*\d+)*)\)(?=\s|[.,;:!?])/u',
            '$1($2)',
            $texto,
        ) ?? $texto;

        return $texto;
    }

    private function removerCabecalhosDePagina(string $texto): string
    {
        $texto = preg_replace(
            '/\bMem Inst Oswaldo Cruz,\s*Rio de Janeiro,\s*Vol\.\s*\d+,\s*\d{4}\s+\d+\|\d+\b/iu',
            ' ',
            $texto,
        ) ?? $texto;

        // "Michele de Souza Bastos et al. 2|7" — partículas (de/da/do) e hífens no nome.
        // "Thalita M?zala-de-Oliveira et al. 2|10" — partícula hifenizada (-de-/-da-…).
        // "Adeilton Alves Brandão 2|2" / "Brand?o 2|2" (EDITORIAL sem "et al.").
        $particula = 'de|da|do|das|dos|del|della|di|e|y|van|von|la|le|el';
        $segmentoNome = '[A-ZÁÉÍÓÚÂÊÔÃÕÇ](?:[a-záéíóúâêôãõç]|\\?)+';
        // Nome(-particula-Nome|-Nome)* — cobre Mézala-de-Oliveira e Smith-Jones.
        $atomo = $segmentoNome.'(?:-(?:(?:'.$particula.')-)?'.$segmentoNome.')*';
        $nomeCabecalho = $atomo.'(?:[ \t]+(?:(?:'.$particula.')[ \t]+)?'.$atomo.'){0,6}';
        $texto = preg_replace(
            '/(?:^|\n)\s*'.$nomeCabecalho.'[ \t]+et al\.[ \t]+\d+\|\d+\s*(?=\n|$)/u',
            "\n",
            $texto,
        ) ?? $texto;

        // Cabeçalho sem "et al.": "Adeilton Alves Brandão 2|2" (linha própria).
        $texto = preg_replace(
            '/(?:^|\n)\s*'.$nomeCabecalho.'[ \t]+\d+\|\d+\s*(?=\n|$)/u',
            "\n",
            $texto,
        ) ?? $texto;

        // Ordem invertida no extrator: "2|2 Adeilton Alves Brandão".
        $texto = preg_replace(
            '/(?:^|\n)\s*\d+\|\d+[ \t]+'.$nomeCabecalho.'\s*(?=\n|$)/u',
            "\n",
            $texto,
        ) ?? $texto;

        // Cabeçalho colado no fluxo (sem quebra): "...evidence. Adeilton Alves Brand?o 2|2 Action (b)".
        $texto = preg_replace(
            '/(?<=[.!?…"”\)])\s*'.$nomeCabecalho.'[ \t]+\d+\|\d+\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ])/u',
            ' ',
            $texto,
        ) ?? $texto;
        $texto = preg_replace(
            '/(?<=[.!?…"”\)])\s*\d+\|\d+[ \t]+'.$nomeCabecalho.'\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ])/u',
            ' ',
            $texto,
        ) ?? $texto;
        // Cabeçalho com et al. colado: "...texto. Thalita M?zala-de-Oliveira et al. 2|10 Next".
        $texto = preg_replace(
            '/(?<=[.!?…"”\)])\s*'.$nomeCabecalho.'[ \t]+et al\.[ \t]+\d+\|\d+\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕÇ])/u',
            ' ',
            $texto,
        ) ?? $texto;

        // Residual "Michele de " (partícula obrigatória) antes de seção/prosa.
        $texto = preg_replace(
            '/(?:^|\n)\s*'.$atomo.'[ \t]+(?:'.$particula.')[ \t]+(?=(?:SUBJECTS AND METHODS|MATERIALS AND METHODS|METHODS|RESULTS|DISCUSSION|CONCLUSIONS?|ACKNOWLEDGEMENTS|REFERENCES)\b)/u',
            "\n",
            $texto,
        ) ?? $texto;
        $texto = preg_replace(
            '/(?:^|\n)\s*'.$atomo.'[ \t]+(?:'.$particula.')[ \t]+(?=\d+\s*mg\/|\d+\s*%|the\s+[a-z])/u',
            "\n",
            $texto,
        ) ?? $texto;

        $texto = preg_replace('/\bspe-\s*Mem Inst\b/iu', 'species. ', $texto) ?? $texto;

        return trim(preg_replace('/[ ]{2,}/u', ' ', $texto) ?? $texto);
    }

    /**
     * PDF Memórias: frase cortada pela TABLE + cabeçalho de página.
     * Ex.: "hyperproteinorrachia (>\nTABLE…\n45 mg/dL), which was…"
     * → "hyperproteinorrachia (> 45 mg/dL), which was…"
     *
     * Âncora obrigatória em "hyperproteinorrachia" + TABLE no miolo — evita
     * costurar outro "(>" legítimo (ex.: pleocytosis) com o "45 mg/dL)" distante.
     */
    private function costurarFrasePartidaPorTabela(string $texto): string
    {
        return preg_replace(
            '/(hyperproteinorrachia\s*\(>)\s*(?=[\s\S]*?\bTABLE\b)[\s\S]*?(\d+(?:[.,]\d+)?\s*mg\/dL\))/iu',
            '$1 $2',
            $texto,
            1,
        ) ?? $texto;
    }

    private function rejeitarArtefatosDePaginaNoCorpo(string $html): void
    {
        $plano = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plano = trim(preg_replace('/\s+/u', ' ', $plano) ?? $plano);

        if (preg_match(
            '/\b[A-ZÁÉÍÓÚÂÊÔÃÕÇ][a-záéíóúâêôãõç]+(?:\s+(?:de|da|do))?\s+(?:SUBJECTS AND METHODS|MATERIALS AND METHODS|RESULTS|DISCUSSION|CONCLUSIONS?)\b/u',
            $plano,
        ) === 1) {
            throw new RuntimeException(
                'Fidelidade violada: residual de cabeçalho de página (Autor et al. N|M) ficou colado ao corpo.'
            );
        }

        if (preg_match('/\bet al\.\s+\d+\|\d+\b/u', $plano) === 1) {
            throw new RuntimeException(
                'Fidelidade violada: cabeçalho de página "et al. N|M" permanece no corpo do artigo.'
            );
        }

        // EDITORIAL: "Adeilton Alves Brandão 2|2" / "Brand?o 2|2" colado na prosa.
        if (preg_match(
            '/\b[A-ZÁÉÍÓÚÂÊÔÃÕÇ](?:[a-záéíóúâêôãõç]|\\?)+(?:\s+(?:de|da|do|das|dos|del|di|e|y|van|von)?\s*[A-ZÁÉÍÓÚÂÊÔÃÕÇ](?:[a-záéíóúâêôãõç]|\\?)+){1,5}\s+\d+\|\d+\b/u',
            $plano,
        ) === 1) {
            throw new RuntimeException(
                'Fidelidade violada: cabeçalho de página "Autor N|M" permanece no corpo do artigo.'
            );
        }
    }

    /**
     * @param  array<string, mixed>  $metadados
     */
    private function inferirInicioCorpo(string $textoPdf, array $metadados): ?int
    {
        $posAccepted = $this->posicaoAposAccepted($textoPdf);

        if ($posAccepted !== null) {
            return $posAccepted;
        }

        $padroes = [
            '/\bINTRODUCTION\b/u',
            '/\bINTRODUÇÃO\b/iu',
            '/\bINTRODUCAO\b/iu',
            '/\bBACKGROUND\b/u',
            '/\bMETHODS?\b/u',
            '/\bMATERIAL(?:S)? AND METHODS?\b/iu',
        ];

        foreach ($padroes as $padrao) {
            if (preg_match($padrao, $textoPdf, $m, PREG_OFFSET_CAPTURE) === 1) {
                return $this->offsetBytesParaMb($textoPdf, (int) $m[0][1]);
            }
        }

        $resumo = trim((string) ($metadados['resumo'] ?? ''));

        if ($resumo !== '') {
            $posResumo = $this->encontrarPosicao($textoPdf, $resumo);

            if ($posResumo !== null) {
                $depois = $posResumo + mb_strlen($resumo);
                $restante = mb_substr($textoPdf, $depois);
                $restante = preg_replace('/^\s*(keywords?|palavras[-\s]?chave|key words)[^\n]{0,400}/iu', '', $restante) ?? $restante;
                $restante = ltrim($restante);

                if ($restante !== '') {
                    return $depois + (mb_strlen(mb_substr($textoPdf, $depois)) - mb_strlen($restante));
                }
            }
        }

        // Fallback: após o primeiro quinto do documento (metadados iniciais).
        $pos = (int) floor(mb_strlen($textoPdf) * 0.12);

        return $pos > 0 ? $pos : null;
    }

    private function inferirInicioReferencias(string $textoPdf, int $apos): ?int
    {
        $trecho = mb_substr($textoPdf, $apos);

        // Sem flag "i": evita a palavra comum "references"/"reference" no corpo.
        if (preg_match_all(
            '/(?:^|\n)\s*(REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)\s*(?:\R|$)/u',
            $trecho,
            $matches,
            PREG_OFFSET_CAPTURE,
        ) === 0) {
            return null;
        }

        foreach ($matches[1] as $match) {
            $posHeading = $this->offsetBytesParaMb($trecho, (int) $match[1]);
            $janela = mb_substr($trecho, $posHeading, 500);

            if (preg_match('/^(?:REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)\s*\R+\s*1\.\s+\p{L}/u', $janela) === 1) {
                return $apos + $posHeading;
            }
        }

        $ultimo = $matches[1][array_key_last($matches[1])];

        return $apos + $this->offsetBytesParaMb($trecho, (int) $ultimo[1]);
    }

    private function offsetBytesParaMb(string $texto, int $byteOffset): int
    {
        return mb_strlen(substr($texto, 0, $byteOffset));
    }

    private function encontrarPosicao(string $haystack, string $needle): ?int
    {
        $needle = trim($needle);

        // Cabeçalhos de seção tipográficos: case-sensitive (evita "references" no corpo).
        if (preg_match('/^(REFERENCES|REFERÊNCIAS|REFERENCIAS|BIBLIOGRAPHY|BIBLIOGRAFIA)$/u', $needle) === 1) {
            $pos = mb_strpos($haystack, $needle);

            return $pos === false ? null : $pos;
        }

        $literal = $this->validador->localizarTrechoLiteral($haystack, $needle);

        if ($literal === null) {
            return null;
        }

        $pos = mb_stripos($haystack, $literal);

        return $pos === false ? null : $pos;
    }

    private function textoParaHtmlLiteral(string $texto): string
    {
        if ($texto === '') {
            return '<p></p>';
        }

        $texto = $this->desifenizarTipografico($texto);
        $texto = $this->promoverTitulosDeLinha($texto);
        // Só quebras reais do PDF (\n\n após promover títulos). Nunca inventar <p> por frase/tamanho.
        $blocos = preg_split("/\n{2,}/u", $texto) ?: [$texto];

        $html = [];

        foreach ($blocos as $bloco) {
            $bloco = trim($bloco);

            if ($bloco === '') {
                continue;
            }

            $bloco = $this->desifenizarTipografico($bloco);
            $bloco = preg_replace("/[ \t]*\n[ \t]*/u", ' ', $bloco) ?? $bloco;
            $bloco = preg_replace('/[ ]{2,}/u', ' ', $bloco) ?? $bloco;

            if ($bloco === '') {
                continue;
            }

            if ($this->pareceTituloDeSecaoLinha($bloco)) {
                $html[] = '<h2><strong>'.e($bloco).'</strong></h2>';

                continue;
            }

            $html[] = '<p>'.e($bloco).'</p>';
        }

        return $html !== [] ? implode('', $html) : '<p>'.e($this->desifenizarTipografico($texto)).'</p>';
    }

    /**
     * Isola linhas curtas de título (ex.: "Target species") antes de colapsar \n → espaço.
     * Só promove quando a linha anterior fecha frase e a seguinte é prosa longa.
     */
    private function promoverTitulosDeLinha(string $texto): string
    {
        $linhas = preg_split("/\n/u", $texto) ?: [$texto];
        $total = count($linhas);
        $saida = [];

        for ($i = 0; $i < $total; $i++) {
            $trim = trim($linhas[$i]);
            $anterior = $i > 0 ? trim($linhas[$i - 1]) : '';
            $seguinte = $i + 1 < $total ? trim($linhas[$i + 1]) : '';

            $anteriorFecha = $anterior === ''
                || preg_match('/[.!?]$/u', $anterior) === 1
                || preg_match('/\.\s*\(\d/u', $anterior) === 1
                || preg_match('/\)$/u', $anterior) === 1;

            $seguinteProsa = $seguinte !== ''
                && mb_strlen($seguinte) >= 35
                && preg_match('/^[A-ZÀ-Ý]/u', $seguinte) === 1;

            if ($anteriorFecha && $seguinteProsa && $this->pareceTituloDeSecaoLinha($trim)) {
                $saida[] = '';
                $saida[] = $trim;
                $saida[] = '';

                continue;
            }

            $saida[] = $linhas[$i];
        }

        return implode("\n", $saida);
    }

    private function pareceTituloDeSecaoLinha(string $linha): bool
    {
        if ($linha === '' || mb_strlen($linha) < 5 || mb_strlen($linha) > 90) {
            return false;
        }

        if (preg_match('/[.;:!?]/u', $linha) === 1 || substr_count($linha, ',') > 0) {
            return false;
        }

        if (preg_match('/^(\d+[\.\)]|\(|\[\d|doi:|https?:|Fig\.|Table\b)/iu', $linha) === 1) {
            return false;
        }

        // Binômio científico na linha → não é título de seção.
        if (preg_match('/\b[A-Z][a-z]{3,}\s+[a-z]{3,}\b/u', $linha) === 1) {
            return false;
        }

        if (preg_match('/^(ACKNOWLEDGEMENTS|AUTHORS(?:[’\'] CONTRIBUTION)?|REFERENCES|INTRODUCTION|SUBJECTS AND METHODS|MATERIALS AND METHODS|METHODS|RESULTS|DISCUSSION|CONCLUSIONS?|BACKGROUND|OBJECTIVES?|FINDINGS|MAIN CONCLUSIONS?|In conclusion)\b/iu', $linha) === 1) {
            return true;
        }

        // Topônimos / nomes geográficos sozinhos não são seções no HTML do portal.
        if (preg_match('/\b(Republic|Guiana|States|America|Brasil|Brazil|Argentina|Mexico|México|Chile|Peru|Colombia|Venezuela|Bolivia|Paraguay|Uruguay|France|Spain|Africa|Asia|Europe|Island|Province|State|City)\b/i', $linha) === 1) {
            return false;
        }

        if (preg_match('/\b(have|has|had|been|being|was|were|are|is|can|will|would|could|should|their|there|these|those|which|while|where|when|what|as|despite|more|some|most|into|from|with|that|this|also|only|even)\b/i', $linha) === 1) {
            return false;
        }

        $palavras = preg_split('/\s+/u', $linha) ?: [];

        if (count($palavras) < 2 || count($palavras) > 10) {
            return false;
        }

        $stop = 0;

        foreach ($palavras as $palavra) {
            if (preg_match('/^(the|and|of|in|to|for|on|by|or|until|after|before|over)$/i', $palavra) === 1) {
                $stop++;
            }
        }

        // No HTML do portal, subtítulos curtos costumam trazer "until/after/species/vectors".
        $pareceSubtituloPortal = preg_match('/\b(until|after|before|species|vectors|control|diagnosis|treatment|surveillance|challenges|strategies|overview)\b/i', $linha) === 1;

        return preg_match('/^[A-ZÀ-Ý]/u', $linha) === 1 && $stop <= 2 && $pareceSubtituloPortal;
    }

    /**
     * @return list<string>
     */
    private function partirEmParagrafosPorFrase(string $texto): array
    {
        if (mb_strlen($texto) <= 700) {
            return [$texto];
        }

        $frases = preg_split('/(?<=[.!?])\s+(?=[A-ZÁÉÍÓÚÂÊÔÃÕ“"])/u', $texto) ?: [$texto];
        $frases = $this->reunirFrasesAposChamadaTabelaFigura($frases);
        $partes = [];
        $atual = '';

        foreach ($frases as $frase) {
            $frase = trim($frase);

            if ($frase === '') {
                continue;
            }

            $candidato = $atual === '' ? $frase : $atual.' '.$frase;

            if (
                mb_strlen($candidato) > 620
                && $atual !== ''
                && ! $this->terminaComChamadaTabelaFigura($atual)
            ) {
                $partes[] = $atual;
                $atual = $frase;

                continue;
            }

            $atual = $candidato;
        }

        if ($atual !== '') {
            $partes[] = $atual;
        }

        return $partes !== [] ? $partes : [$texto];
    }

    /**
     * @param  list<string>  $frases
     * @return list<string>
     */
    private function reunirFrasesAposChamadaTabelaFigura(array $frases): array
    {
        $reunidas = [];

        foreach ($frases as $frase) {
            $frase = trim($frase);

            if ($frase === '') {
                continue;
            }

            if ($reunidas !== [] && $this->terminaComChamadaTabelaFigura($reunidas[array_key_last($reunidas)])) {
                $reunidas[array_key_last($reunidas)] .= ' '.$frase;

                continue;
            }

            $reunidas[] = $frase;
        }

        return $reunidas;
    }

    private function terminaComChamadaTabelaFigura(string $texto): bool
    {
        return preg_match(
            '/\((?:Table|Tabela|Figure|Figura|Fig\.?)(?:\s*,\s*(?:Table|Tabela|Figure|Figura|Fig\.?))*\)\.?\s*$/iu',
            trim($texto),
        ) === 1;
    }

    /**
     * @return list<string>
     */
    private function referenciasLiterais(string $textoRefs): array
    {
        if ($textoRefs === '') {
            return [];
        }

        $linhas = preg_split("/\n+/u", $textoRefs) ?: [];
        $referencias = [];
        $atual = '';

        foreach ($linhas as $linha) {
            $linha = trim($linha);

            if ($linha === '') {
                if ($atual !== '') {
                    $referencias[] = $atual;
                    $atual = '';
                }

                continue;
            }

            // Cabeçalho da seção não entra como referência.
            if ($atual === '' && preg_match('/^(references|referências|bibliografia)\b/iu', $linha) === 1) {
                continue;
            }

            if ($atual === '') {
                $atual = $linha;

                continue;
            }

            // Nova referência: "1. Autor..." ou "[1] Autor..." — não anos entre parênteses ("1944)").
            if (preg_match('/^(\[\d{1,3}\]|\d{1,3}\.)\s+\S/u', $linha) === 1) {
                $referencias[] = $atual;
                $atual = $linha;

                continue;
            }

            $atual .= ' '.$linha;
        }

        if ($atual !== '') {
            $referencias[] = $atual;
        }

        $normalizar = new NormalizarTextoReferencia;

        return array_values(array_filter(
            array_map(function (string $ref) use ($normalizar): string {
                return $normalizar->normalizar($this->compactarEspacosPreservandoTexto($ref));
            }, $referencias),
            static fn (string $ref): bool => $ref !== ''
                && mb_strlen($ref) >= 20
                && preg_match('/^Mem Inst Oswaldo|^online\s*\|/iu', $ref) !== 1
                && preg_match('/^\d{4}\)\s/u', $ref) !== 1,
        ));
    }
}

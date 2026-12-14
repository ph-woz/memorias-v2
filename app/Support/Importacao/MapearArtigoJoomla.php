<?php

namespace App\Support\Importacao;

use App\Enums\StatusArtigo;
use App\Models\Artigo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class MapearArtigoJoomla
{
    public const CATEGORIA_EXTRA_ID_OFFSET = 1_000_000;

    public function __construct(private readonly ReescreverUrlsMidiaLegado $midias) {}

    public function texto(?string $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim($this->corrigirCharset($valor));

        return $texto !== '' ? $texto : null;
    }

    /**
     * Texto puro de um campo "nome_site" do legado, que guarda HTML ("<p>Drug</p>",
     * às vezes codificado como "&lt;p&gt;…").
     */
    public function textoDoHtml(?string $valor): ?string
    {
        $texto = $this->texto($valor);

        if ($texto === null) {
            return null;
        }

        for ($tentativa = 0; $tentativa < 3 && preg_match('/&(?:amp;)*lt;\/?[a-z]/i', $texto) === 1; $tentativa++) {
            $texto = html_entity_decode($texto, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        $texto = html_entity_decode(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', $texto)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $texto));

        return $texto !== '' ? $texto : null;
    }

    public function html(?string $valor, bool $manterMenorQueFinal = false): ?string
    {
        $texto = $this->texto($valor);

        return $texto !== null ? $this->fecharHtml($this->midias->html($texto), $manterMenorQueFinal) : null;
    }

    /**
     * Repara HTML cortado no legado sem mexer no texto: remove a tag pela metade no fim
     * (campo truncado, ex.: "…assay</p") e fecha as tags que ficaram abertas, para que
     * o fragmento não engula o restante da página.
     */
    /**
     * @param  bool  $manterMenorQueFinal  "<" solto no fim vira texto: no corpo do artigo o legado o exibe
     *                                     ("factor 1<"); nos títulos ele some.
     */
    public function fecharHtml(?string $valor, bool $manterMenorQueFinal = false): ?string
    {
        if ($valor === null) {
            return null;
        }

        $html = $manterMenorQueFinal ? (string) preg_replace('/<$/', '&lt;', $valor) : $valor;
        $html = (string) preg_replace('/<\/?(?:[a-zA-Z][^<>]*)?$/', '', $html);
        $vazias = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'];
        $abertas = [];

        preg_match_all('/<(\/?)([a-zA-Z][a-zA-Z0-9]*)\b[^>]*?(\/?)>/', $html, $tags, PREG_SET_ORDER);

        foreach ($tags as [, $fechamento, $nome, $autoFechada]) {
            $nome = strtolower($nome);

            if (in_array($nome, $vazias, true) || $autoFechada === '/') {
                continue;
            }

            if ($fechamento === '') {
                $abertas[] = $nome;

                continue;
            }

            $posicao = array_search($nome, array_reverse($abertas, true), true);

            if ($posicao !== false) {
                $abertas = array_slice($abertas, 0, $posicao);
            }
        }

        foreach (array_reverse($abertas) as $nome) {
            $html .= '</'.$nome.'>';
        }

        return $html;
    }

    public function htmlOuVazio(?string $valor): string
    {
        return $this->html($valor) ?? '';
    }

    public function data(?string $valor): ?Carbon
    {
        if ($valor === null || $valor === '' || str_starts_with($valor, '0000-00-00')) {
            return null;
        }

        try {
            return Carbon::parse($valor);
        } catch (\Throwable) {
            return null;
        }
    }

    public function slug(?string $valor, int $id, string $fallback): string
    {
        $base = $this->texto($valor) ?? $fallback;
        $slug = Str::slug(html_entity_decode(strip_tags($base), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($slug === '') {
            $slug = 'item-'.$id;
        }

        return Str::limit($slug, 240, '').'-'.$id;
    }

    /**
     * @param  object{
     *     id: int|string,
     *     tipo_artigo_id: int|string,
     *     categoria_id: int|string,
     *     nome: string,
     *     nome_site: ?string,
     *     nome_url: ?string,
     *     conteudo: ?string,
     *     doi: ?string,
     *     autores: ?string,
     *     endereco_instituicao: ?string,
     *     resumo: ?string,
     *     autor_correspondente: ?string,
     *     accepted: int|string|null,
     *     ativo: int|string,
     *     lixeira: int|string,
     *     data_registro: ?string,
     *     data_alteracao: ?string
     * }  $row
     * @return array<string, mixed>
     */
    public function artigo(object $row, int $cadastranteId): array
    {
        $id = (int) $row->id;
        $titulo = $this->html($row->nome_site) ?? $this->texto($row->nome) ?? 'Artigo '.$id;
        $autoresHtml = $this->fecharHtml($this->midias->html($this->normalizarAutoresHtml($row->autores ?? null)));
        $criadoEm = $this->data($row->data_registro) ?? now();
        $atualizadoEm = $this->data($row->data_alteracao) ?? $criadoEm;
        $lixeira = (int) $row->lixeira === 1;
        $ativo = (int) $row->ativo === 1;

        $status = (! $lixeira && $ativo) ? StatusArtigo::Publicado : StatusArtigo::Rascunho;
        $publicadoEm = $status === StatusArtigo::Publicado ? $criadoEm : null;

        $tipoId = (int) $row->tipo_artigo_id;

        return [
            'id' => $id,
            'cadastrante_id' => $cadastranteId,
            'tipo_artigo_id' => $tipoId > 0 ? $tipoId : null,
            'titulo' => $titulo,
            'referencia_interna' => $this->texto($row->nome ?? null),
            'slug' => $this->slug($row->nome_url ?? null, $id, $titulo),
            'doi' => $this->texto($row->doi),
            'paginas' => $this->texto($row->pages ?? null),
            'foto' => null,
            'resumo' => $this->html($row->resumo),
            'conteudo' => $this->html($row->conteudo, manterMenorQueFinal: true) ?? '<p></p>',
            'autores_html' => $autoresHtml,
            'titulo_referencias' => null,
            'endereco_instituicoes' => $this->html($row->endereco_instituicao),
            'autor_correspondente' => $this->html($row->autor_correspondente),
            'seo_titulo' => null,
            'seo_descricao' => null,
            'seo_palavras_chave' => null,
            'status' => $status->value,
            'artigos_aceitos' => (bool) ((int) ($row->accepted ?? 0)),
            'publicado_em' => $publicadoEm,
            'created_at' => $criadoEm,
            'updated_at' => $atualizadoEm,
            'deleted_at' => $lixeira ? ($atualizadoEm ?? now()) : null,
            'deletado_por' => null,
        ];
    }

    /**
     * @return list<array{artigo_id: int, nome: string, marcadores_afiliacao: ?string, ordem: int, created_at: Carbon, updated_at: Carbon}>
     */
    public function autoresDoHtml(int $artigoId, ?string $autoresHtml): array
    {
        if ($autoresHtml === null || trim($autoresHtml) === '') {
            return [];
        }

        $agora = now();
        $linhas = [];

        foreach (Artigo::autoresDeHtml($autoresHtml) as $ordem => $autor) {
            $linhas[] = [
                'artigo_id' => $artigoId,
                'nome' => Str::limit($autor['nome'], 255, ''),
                'marcadores_afiliacao' => $autor['marcadores'],
                'ordem' => $ordem,
                'created_at' => $agora,
                'updated_at' => $agora,
            ];
        }

        return $linhas;
    }

    public function normalizarAutoresHtml(?string $autores): ?string
    {
        $texto = $this->texto($autores);

        if ($texto === null) {
            return null;
        }

        if (str_contains($texto, '<')) {
            return $texto;
        }

        return '<p>'.e($texto).'</p>';
    }

    /**
     * Desfaz UTF-8 gravado duas vezes no legado ("MaranhÃ£o" → "Maranhão"), só quando o texto
     * inteiro volta a ser UTF-8 válido e sem o padrão "Ã"/"Â" + caractere de continuação.
     */
    public function desfazerMojibake(?string $valor): ?string
    {
        if ($valor === null || preg_match('/[\x{00C2}\x{00C3}][\x{0080}-\x{00BF}]/u', $valor) !== 1) {
            return $valor;
        }

        $bytes = @mb_convert_encoding($valor, 'ISO-8859-1', 'UTF-8');

        if (! is_string($bytes) || ! mb_check_encoding($bytes, 'UTF-8') || str_contains($bytes, '?') && ! str_contains($valor, '?')) {
            return $valor;
        }

        return preg_match('/[\x{00C2}\x{00C3}][\x{0080}-\x{00BF}]/u', $bytes) === 1 ? $valor : $bytes;
    }

    public function corrigirCharset(string $valor): string
    {
        if ($valor === '') {
            return $valor;
        }

        if (mb_check_encoding($valor, 'UTF-8')) {
            return $valor;
        }

        $convertido = @mb_convert_encoding($valor, 'UTF-8', 'ISO-8859-1,Windows-1252,UTF-8');

        return is_string($convertido) ? $convertido : $valor;
    }
}

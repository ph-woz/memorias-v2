<?php

namespace App\Http\Requests\Artigos\Concerns;

use App\Enums\StatusArtigo;
use App\Support\Artigos\NormalizarTextoReferencia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

trait NormalizaDadosArtigo
{
    /**
     * @return array{
     *     titulo: string,
     *     referencia_interna: ?string,
     *     slug: string,
     *     doi: ?string,
     *     tipo_artigo_id: ?int,
     *     resumo: ?string,
     *     conteudo: string,
     *     endereco_instituicoes: ?string,
     *     autor_correspondente: ?string,
     *     status: StatusArtigo,
     *     artigos_aceitos: bool,
     *     categorias: list<int>,
     *     autores_html: string,
     *     palavras_chave: list<string>,
     *     areas_tematicas: list<string>,
     *     etiquetas: list<string>,
     *     referencias: list<string>,
     *     documentos: list<array{id?: int, titulo: string, url?: string|null, arquivo?: UploadedFile|null}>,
     *     seo_titulo: ?string,
     *     seo_descricao: ?string,
     *     seo_palavras_chave: ?string,
     *     publicado_em: ?Carbon,
     *     foto: ?UploadedFile
     * }
     */
    public function dadosArtigo(): array
    {
        $payload = $this->validated();
        $status = StatusArtigo::from($payload['status']);

        $titulo = (string) $payload['titulo'];

        return [
            'titulo' => $titulo,
            'referencia_interna' => $this->textoOpcional($payload['referencia_interna'] ?? null),
            'slug' => trim((string) ($payload['slug'] ?? '')) !== ''
                ? (string) $payload['slug']
                : $this->textoPlanoDeHtml($titulo),
            'doi' => $this->textoOpcional($payload['doi'] ?? null),
            'tipo_artigo_id' => isset($payload['tipo_artigo_id']) && $payload['tipo_artigo_id'] !== ''
                ? (int) $payload['tipo_artigo_id']
                : null,
            'resumo' => $this->htmlOpcional($payload['resumo'] ?? null),
            'conteudo' => $payload['conteudo'],
            'endereco_instituicoes' => $this->htmlOpcional($payload['endereco_instituicoes'] ?? null),
            'autor_correspondente' => $this->htmlOpcional($payload['autor_correspondente'] ?? null),
            'status' => $status,
            'artigos_aceitos' => (bool) ($payload['artigos_aceitos'] ?? false),
            'categorias' => $this->idsLimpos($payload['categorias'] ?? []),
            'autores_html' => (string) $payload['autores_html'],
            'palavras_chave' => $this->textosLimpos($payload['palavras_chave'] ?? []),
            'areas_tematicas' => $this->textosLimpos($payload['areas_tematicas'] ?? []),
            'etiquetas' => $this->textosLimpos($payload['etiquetas'] ?? []),
            'referencias' => $this->referenciasLimpas($payload['referencias'] ?? []),
            'documentos' => $this->documentosLimpos($payload['documentos'] ?? []),
            'seo_titulo' => $this->textoOpcional($payload['seo_titulo'] ?? null),
            'seo_descricao' => $this->textoOpcional($payload['seo_descricao'] ?? null),
            'seo_palavras_chave' => $this->textoOpcional($payload['seo_palavras_chave'] ?? null),
            'publicado_em' => $status === StatusArtigo::Publicado
                ? (isset($payload['publicado_em']) && $payload['publicado_em'] !== ''
                    ? Carbon::parse($payload['publicado_em'])
                    : now())
                : null,
            'foto' => ($payload['foto'] ?? null) instanceof UploadedFile ? $payload['foto'] : null,
        ];
    }

    protected function prepareForValidation(): void
    {
        $tipoArtigoId = $this->input('tipo_artigo_id');

        $this->merge([
            'artigos_aceitos' => $this->boolean('artigos_aceitos'),
            'titulo' => $this->htmlComTextoOuVazio($this->input('titulo')),
            'autores_html' => $this->htmlComTextoOuVazio($this->input('autores_html')),
            'tipo_artigo_id' => $tipoArtigoId === '' || $tipoArtigoId === null
                ? null
                : $tipoArtigoId,
        ]);
    }

    /**
     * @param  list<mixed>  $valores
     * @return list<int>
     */
    private function idsLimpos(array $valores): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $valor): int => (int) $valor, $valores),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @param  list<mixed>  $valores
     * @return list<string>
     */
    private function textosLimpos(array $valores): array
    {
        return array_values(array_filter(
            array_map(
                static fn (mixed $valor): string => trim((string) $valor),
                $valores,
            ),
            static fn (string $valor): bool => $valor !== '',
        ));
    }

    /**
     * @param  list<mixed>  $valores
     * @return list<string>
     */
    private function referenciasLimpas(array $valores): array
    {
        $normalizar = app(NormalizarTextoReferencia::class);

        return array_values(array_filter(
            array_map(
                fn (mixed $valor): string => $normalizar->normalizar((string) $valor),
                $valores,
            ),
            static fn (string $valor): bool => $valor !== '',
        ));
    }

    /**
     * @param  list<mixed>  $documentos
     * @return list<array{id?: int, titulo: string, url?: string|null, arquivo?: UploadedFile|null}>
     */
    private function documentosLimpos(array $documentos): array
    {
        $limpos = [];

        foreach ($documentos as $documento) {
            if (! is_array($documento)) {
                continue;
            }

            $titulo = trim((string) ($documento['titulo'] ?? ''));

            if ($titulo === '') {
                continue;
            }

            $item = [
                'titulo' => $titulo,
                'url' => $this->textoOpcional($documento['url'] ?? null),
                'arquivo' => ($documento['arquivo'] ?? null) instanceof UploadedFile
                    ? $documento['arquivo']
                    : null,
            ];

            if (isset($documento['id']) && $documento['id'] !== '' && $documento['id'] !== null) {
                $item['id'] = (int) $documento['id'];
            }

            $limpos[] = $item;
        }

        return $limpos;
    }

    private function textoOpcional(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $texto = trim((string) $value);

        return $texto !== '' ? $texto : null;
    }

    private function htmlOpcional(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $html = trim((string) $value);
        $texto = $this->textoPlanoDeHtml($html);

        return $texto !== '' ? $html : null;
    }

    private function htmlComTextoOuVazio(mixed $value): string
    {
        $html = trim((string) ($value ?? ''));

        return $this->textoPlanoDeHtml($html) !== '' ? $html : '';
    }

    private function textoPlanoDeHtml(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}

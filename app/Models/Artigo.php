<?php

namespace App\Models;

use App\Enums\StatusArtigo;
use App\Support\Artigos\NormalizarTextoReferencia;
use Database\Factories\ArtigoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Artigo extends Model
{
    /** @use HasFactory<ArtigoFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'artigos';

    protected $fillable = [
        'cadastrante_id',
        'tipo_artigo_id',
        'titulo',
        'referencia_interna',
        'slug',
        'doi',
        'paginas',
        'foto',
        'resumo',
        'conteudo',
        'autores_html',
        'titulo_referencias',
        'endereco_instituicoes',
        'autor_correspondente',
        'seo_titulo',
        'seo_descricao',
        'seo_palavras_chave',
        'status',
        'artigos_aceitos',
        'publicado_em',
        'deletado_por',
    ];

    protected $appends = [
        'url_foto',
    ];

    protected function casts(): array
    {
        return [
            'status' => StatusArtigo::class,
            'artigos_aceitos' => 'boolean',
            'publicado_em' => 'datetime',
        ];
    }

    public function rotuloArtigosAceitos(): string
    {
        return $this->artigos_aceitos ? __('Yes') : __('No');
    }

    protected function urlFoto(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->foto === null || $this->foto === '') {
                return null;
            }

            if (str_starts_with($this->foto, 'http://') || str_starts_with($this->foto, 'https://')) {
                return $this->foto;
            }

            return Storage::disk('public')->url($this->foto);
        });
    }

    public function cadastrante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cadastrante_id');
    }

    public function tipoArtigo(): BelongsTo
    {
        return $this->belongsTo(TipoArtigo::class, 'tipo_artigo_id');
    }

    public function deletadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deletado_por');
    }

    public function autores(): HasMany
    {
        return $this->hasMany(ArtigoAutor::class)->orderBy('ordem');
    }

    public function referencias(): HasMany
    {
        return $this->hasMany(ArtigoReferencia::class)->orderBy('ordem');
    }

    /**
     * Número exibido de cada referência (mesmos índices de $this->referencias->values()).
     * Como no legado, usa a ordem salva, que pode ter saltos (…13, 15…); se ela for
     * inválida ou repetida, numera em sequência.
     *
     * @return list<int>
     */
    public function numerosDasReferencias(): array
    {
        $ordens = $this->referencias->values()->map(fn (ArtigoReferencia $referencia): int => (int) $referencia->ordem)->all();

        // Como no legado: o número exibido é o gravado, mesmo repetido ("02. 02. 02. 04.").
        if ($ordens !== [] && min($ordens) > 0) {
            return $ordens;
        }

        return range(1, max(1, count($ordens)));
    }

    /**
     * Título da seção de referências como no PDF (ex.: REFERENCES), sem traduzir pela UI.
     */
    public function tituloSecaoReferencias(): string
    {
        $salvo = trim((string) ($this->titulo_referencias ?? ''));

        if ($salvo !== '') {
            return self::normalizarTituloReferenciasDoPdf($salvo);
        }

        return $this->inferirTituloReferenciasDoConteudo() ?? __('Referências');
    }

    public static function normalizarTituloReferenciasDoPdf(string $marcador): string
    {
        $titulo = trim(preg_replace('/\s+/u', ' ', $marcador) ?? $marcador);
        $titulo = rtrim($titulo, " \t.:;-");

        if (preg_match('/^(REFERENCES?|REFER[EÊ]NCIAS?|BIBLIOGRAPHY|BIBLIOGRAFIA)\b/iu', $titulo, $m) === 1) {
            $titulo = $m[1];
        }

        return match (true) {
            preg_match('/^REFERENCES?$/iu', $titulo) === 1 => 'REFERENCES',
            preg_match('/^REFER[EÊ]NCIAS?$/iu', $titulo) === 1 => 'REFERÊNCIAS',
            preg_match('/^BIBLIOGRAPHY$/iu', $titulo) === 1 => 'BIBLIOGRAPHY',
            preg_match('/^BIBLIOGRAFIA$/iu', $titulo) === 1 => 'BIBLIOGRAFIA',
            default => $titulo !== '' ? $titulo : 'REFERENCES',
        };
    }

    private function inferirTituloReferenciasDoConteudo(): ?string
    {
        $conteudo = (string) $this->conteudo;

        if (preg_match('/\bACKNOWLEDGEMENTS?\b|\bAUTHORS?[\'’]\s*CONTRIBUTIONS?\b|\bIn conclusion\b/u', $conteudo) === 1) {
            return 'REFERENCES';
        }

        if (preg_match('/\bAGRADECIMENTOS\b|\bCONTRIBUI[CÇ][AÃ]O DOS AUTORES\b|\bEm conclus[aã]o\b/iu', $conteudo) === 1) {
            return 'REFERÊNCIAS';
        }

        return null;
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(ArtigoDocumento::class)->orderBy('ordem')->orderBy('id');
    }

    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class, 'artigo_categoria', 'artigo_id', 'categoria_id');
    }

    public function palavrasChave(): BelongsToMany
    {
        // Como no legado: o artigo mostra as palavras-chave vinculadas mesmo que estejam na lixeira.
        return $this->belongsToMany(PalavraChave::class, 'artigo_palavra_chave', 'artigo_id', 'palavra_chave_id')
            ->withTrashed()
            ->withPivot('ordem')
            ->orderByPivot('ordem');
    }

    public function areasTematicas(): BelongsToMany
    {
        return $this->belongsToMany(AreaTematica::class, 'artigo_area_tematica', 'artigo_id', 'area_tematica_id');
    }

    public function etiquetas(): BelongsToMany
    {
        return $this->belongsToMany(Etiqueta::class, 'artigo_etiqueta', 'artigo_id', 'etiqueta_id');
    }

    public function scopePublicados(Builder $query): Builder
    {
        return $query
            ->where('status', StatusArtigo::Publicado)
            ->whereNotNull('publicado_em')
            ->where('publicado_em', '<=', now());
    }

    public function scopeBuscar(Builder $query, string $termo): Builder
    {
        $termo = trim($termo);

        if ($termo === '') {
            return $query;
        }

        $like = '%'.addcslashes($termo, '%_\\').'%';

        return $query->where(function (Builder $busca) use ($like): void {
            $busca->whereLike('titulo', $like)
                ->orWhereLike('resumo', $like)
                ->orWhereLike('doi', $like)
                ->orWhereLike('autores_html', $like)
                ->orWhereLike('seo_titulo', $like)
                ->orWhereLike('seo_palavras_chave', $like)
                ->orWhereHas(
                    'autores',
                    static fn (Builder $autores): Builder => $autores->whereLike('nome', $like),
                )
                ->orWhereHas(
                    'palavrasChave',
                    static fn (Builder $palavras): Builder => $palavras->whereLike('nome', $like),
                )
                ->orWhereHas(
                    'areasTematicas',
                    static fn (Builder $areas): Builder => $areas->whereLike('nome', $like),
                );
        });
    }

    public function estaPublicado(): bool
    {
        return $this->status === StatusArtigo::Publicado;
    }

    /**
     * Conteúdo para exibição: o legado troca "| " por " |" no corpo do artigo ("SUBMISSION | RECEIVED"
     * aparece como "SUBMISSION  |RECEIVED"); o site reproduz para ficar igual.
     */
    public function conteudoParaExibicao(): string
    {
        return str_replace('| ', ' |', (string) $this->conteudo);
    }

    /**
     * Título para exibição: como no legado, a quebra de linha gravada no título não aparece no site.
     */
    public function tituloParaExibicao(): string
    {
        return (string) preg_replace('/<br\s*\/?>/i', '', (string) $this->titulo);
    }

    public function tituloTextoPlano(): string
    {
        return trim(html_entity_decode(strip_tags((string) $this->titulo), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function autoresTextoPlano(): string
    {
        return trim(html_entity_decode(strip_tags((string) $this->autores_html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @param  list<string|array{nome: string, marcadores?: ?string}>  $autores
     */
    public static function htmlDeAutores(array $autores): ?string
    {
        $partes = [];

        foreach ($autores as $autor) {
            if (is_array($autor)) {
                $nome = trim((string) ($autor['nome'] ?? ''));
                $marcadores = trim((string) ($autor['marcadores'] ?? ''));
            } else {
                $nome = trim((string) $autor);
                $marcadores = '';
            }

            if ($nome === '') {
                continue;
            }

            $html = e($nome);

            if ($marcadores !== '') {
                $html .= '<sup>'.e($marcadores).'</sup>';
            }

            $partes[] = $html;
        }

        if ($partes === []) {
            return null;
        }

        return '<p>'.implode(', ', $partes).'</p>';
    }

    /**
     * @return list<array{nome: string, marcadores: ?string}>
     */
    public static function autoresDeHtml(string $autoresHtml): array
    {
        $html = trim($autoresHtml);

        if ($html === '') {
            return [];
        }

        // Mantém apenas <sup> (índices de afiliação) e remove o restante das tags.
        $html = preg_replace('/<(?!\/?sup\b)[^>]*>/iu', '', $html) ?? $html;
        $html = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $html = trim(preg_replace('/\s+/u', ' ', $html) ?? $html);

        if (preg_match_all(
            '/([^,<;]+?)(?:\s*<sup>\s*([^<]*?)\s*<\/sup>)?\s*(?:[,;]|$)/iu',
            $html,
            $matches,
            PREG_SET_ORDER,
        ) > 0) {
            $autores = [];

            foreach ($matches as $match) {
                $nome = trim(strip_tags($match[1]));
                $nome = trim(preg_replace('/\s+/u', ' ', $nome) ?? $nome);
                $marcadores = isset($match[2]) ? preg_replace('/\s+/u', '', $match[2]) : '';

                if ($nome === '') {
                    continue;
                }

                $autores[] = [
                    'nome' => $nome,
                    'marcadores' => $marcadores !== '' ? $marcadores : null,
                ];
            }

            if ($autores !== []) {
                return $autores;
            }
        }

        $texto = trim(strip_tags($html));
        $partes = preg_split('/\s*[,;]\s*/u', $texto) ?: [];

        return array_values(array_filter(array_map(
            static function (string $nome): array {
                $nome = trim(preg_replace('/\s+/u', ' ', $nome) ?? '');

                return [
                    'nome' => $nome,
                    'marcadores' => null,
                ];
            },
            $partes,
        ), static fn (array $autor): bool => $autor['nome'] !== ''));
    }

    /**
     * @param  list<string|array{nome: string, marcadores?: ?string}>  $autores
     */
    public function sincronizarAutores(array $autores): void
    {
        $this->autores()->delete();

        foreach ($autores as $ordem => $autor) {
            if (is_array($autor)) {
                $nome = trim((string) ($autor['nome'] ?? ''));
                $marcadores = trim((string) ($autor['marcadores'] ?? ''));
            } else {
                $nome = trim((string) $autor);
                $marcadores = '';
            }

            if ($nome === '') {
                continue;
            }

            $this->autores()->create([
                'nome' => $nome,
                'marcadores_afiliacao' => $marcadores !== '' ? $marcadores : null,
                'ordem' => $ordem,
            ]);
        }

        $this->forceFill([
            'autores_html' => self::htmlDeAutores($autores),
        ])->save();
    }

    public function sincronizarAutoresHtml(?string $html): void
    {
        $this->forceFill([
            'autores_html' => $html,
        ])->save();

        $this->autores()->delete();

        foreach (self::autoresDeHtml((string) $html) as $ordem => $autor) {
            $this->autores()->create([
                'nome' => $autor['nome'],
                'marcadores_afiliacao' => $autor['marcadores'],
                'ordem' => $ordem,
            ]);
        }
    }

    /**
     * @param  list<int|string>  $ids
     */
    public function sincronizarCategorias(array $ids): void
    {
        $this->categorias()->sync($this->idsUnicos($ids));
    }

    /**
     * @param  list<string>  $nomes
     */
    public function sincronizarPalavrasChave(array $nomes): void
    {
        $this->palavrasChave()->sync($this->idsUnicosPorNome($nomes, PalavraChave::class));
    }

    /**
     * @param  list<string>  $nomes
     */
    public function sincronizarAreasTematicas(array $nomes): void
    {
        $this->areasTematicas()->sync($this->idsUnicosPorNome($nomes, AreaTematica::class));
    }

    /**
     * @param  list<string>  $nomes
     */
    public function sincronizarEtiquetas(array $nomes): void
    {
        $this->etiquetas()->sync($this->idsUnicosPorNome($nomes, Etiqueta::class));
    }

    /**
     * @param  list<string>  $referencias
     */
    public function sincronizarReferencias(array $referencias): void
    {
        $normalizar = app(NormalizarTextoReferencia::class);
        $this->referencias()->delete();

        foreach ($referencias as $ordem => $texto) {
            $limpo = $normalizar->normalizar((string) $texto);

            if ($limpo === '') {
                continue;
            }

            $this->referencias()->create([
                'texto' => $limpo,
                'ordem' => $ordem,
            ]);
        }
    }

    /**
     * @param  list<array{id?: int, titulo: string, url?: string|null, arquivo?: UploadedFile|null}>  $documentos
     */
    public function sincronizarDocumentos(array $documentos): void
    {
        $existentes = $this->documentos()->get()->keyBy('id');
        $idsMantidos = [];

        foreach ($documentos as $ordem => $item) {
            $id = isset($item['id']) ? (int) $item['id'] : null;
            $url = $this->textoOpcional($item['url'] ?? null);
            $arquivoUpload = ($item['arquivo'] ?? null) instanceof UploadedFile
                ? $item['arquivo']
                : null;

            /** @var ArtigoDocumento|null $documento */
            $documento = $id !== null && $id > 0
                ? $existentes->get($id)
                : null;

            if ($documento === null) {
                $documento = new ArtigoDocumento(['artigo_id' => $this->id]);
            }

            $documento->titulo = trim((string) $item['titulo']);
            $documento->ordem = (int) $ordem;

            if ($arquivoUpload !== null) {
                $documento->arquivo = $this->armazenarDocumento($arquivoUpload, $documento->arquivo);
                $documento->url = null;
            } elseif ($url !== null) {
                $this->excluirArquivoPublico($documento->arquivo);
                $documento->arquivo = null;
                $documento->url = $url;
            }

            $documento->save();
            $idsMantidos[] = $documento->id;
        }

        $existentes
            ->reject(fn (ArtigoDocumento $documento): bool => in_array($documento->id, $idsMantidos, true))
            ->each(function (ArtigoDocumento $documento): void {
                $this->excluirArquivoPublico($documento->arquivo);
                $documento->delete();
            });
    }

    public function excluirPor(User $usuario): void
    {
        $this->forceFill([
            'deletado_por' => $usuario->id,
        ])->save();

        $this->delete();
    }

    public function restaurar(): void
    {
        $this->restore();

        $this->forceFill([
            'deletado_por' => null,
        ])->save();
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function idsUnicos(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /**
     * @param  list<string>  $nomes
     * @param  class-string<PalavraChave|AreaTematica|Etiqueta>  $modelClass
     * @return list<int>
     */
    private function idsUnicosPorNome(array $nomes, string $modelClass): array
    {
        $ids = [];
        $vistos = [];

        foreach ($nomes as $nome) {
            $chave = Str::lower($nome);

            if (isset($vistos[$chave])) {
                continue;
            }

            $vistos[$chave] = true;
            $ids[] = $modelClass::encontrarOuCriarPorNome($nome)->id;
        }

        return $ids;
    }

    private function armazenarDocumento(UploadedFile $arquivo, ?string $arquivoAnterior = null): string
    {
        $extensao = strtolower($arquivo->getClientOriginalExtension() ?: $arquivo->extension() ?: 'bin');
        $caminho = 'artigos/documentos/'.Str::uuid()->toString().'.'.$extensao;

        Storage::disk('public')->putFileAs(
            dirname($caminho),
            $arquivo,
            basename($caminho),
        );

        $this->excluirArquivoPublico($arquivoAnterior);

        return $caminho;
    }

    private function excluirArquivoPublico(?string $caminho): void
    {
        if ($caminho === null || $caminho === '' || $this->ehUrlExterna($caminho)) {
            return;
        }

        Storage::disk('public')->delete($caminho);
    }

    private function ehUrlExterna(string $caminho): bool
    {
        return str_starts_with($caminho, 'http://') || str_starts_with($caminho, 'https://');
    }

    private function textoOpcional(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $texto = trim((string) $value);

        return $texto !== '' ? $texto : null;
    }
}

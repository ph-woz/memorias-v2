<?php

namespace App\Models;

use Database\Factories\ArtigoDocumentoFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ArtigoDocumento extends Model
{
    /** @use HasFactory<ArtigoDocumentoFactory> */
    use HasFactory;

    protected $table = 'artigo_documentos';

    protected $fillable = [
        'artigo_id',
        'titulo',
        'arquivo',
        'nome_original',
        'url',
        'ordem',
    ];

    protected $appends = [
        'url_arquivo',
        'nome_arquivo',
    ];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
        ];
    }

    protected function urlArquivo(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->arquivo !== null && $this->arquivo !== '') {
                if (str_starts_with($this->arquivo, 'http://') || str_starts_with($this->arquivo, 'https://')) {
                    return $this->arquivo;
                }

                if (Storage::disk('public')->exists($this->arquivo)) {
                    // Migrados do Joomla: mesma URL de download do legado (nome original no anexo).
                    if (str_starts_with($this->arquivo, 'legado/') && $this->exists) {
                        return route('site.legado.artigo', ['legadoId' => $this->getKey(), 'task' => 'artigo.download']);
                    }

                    return Storage::disk('public')->url($this->arquivo);
                }
            }

            if ($this->url !== null && $this->url !== '') {
                return $this->url;
            }

            return $this->urlLegadoDeDownload();
        });
    }

    /**
     * Link no site Joomla quando o binário ainda não está no disco local.
     */
    public function urlLegadoDeDownload(): ?string
    {
        $base = config('memorias.legacy_public_url');

        if (! is_string($base) || $base === '' || ! $this->exists || ! str_starts_with((string) $this->arquivo, 'legado/')) {
            return null;
        }

        // No Joomla o id da URL de download é o do arquivo (preservado na migração), não o do artigo.
        return rtrim($base, '/').'/article/'.$this->getKey().'?task=artigo.download';
    }

    protected function nomeArquivo(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->arquivo === null || $this->arquivo === '') {
                return null;
            }

            return basename($this->arquivo);
        });
    }

    /**
     * Rótulo curto para botões no site (PDF, HTML, DOC…), no estilo Memórias/IOC.
     */
    public function rotuloBotao(): string
    {
        $titulo = trim((string) $this->titulo);

        if ($titulo !== '' && mb_strlen($titulo) <= 40) {
            return mb_strtoupper($titulo);
        }

        $origem = $this->arquivo ?: $this->url ?: $titulo;
        $extensao = strtolower(pathinfo((string) $origem, PATHINFO_EXTENSION));

        return match ($extensao) {
            'pdf' => 'PDF',
            'html', 'htm' => 'HTML',
            'doc', 'docx' => 'DOC',
            'odt' => 'ODT',
            'rtf' => 'RTF',
            'txt' => 'TXT',
            'zip' => 'ZIP',
            'jpg', 'jpeg', 'png', 'webp', 'gif' => 'IMG',
            default => $titulo !== ''
                ? mb_strtoupper(mb_substr($titulo, 0, 12))
                : 'LINK',
        };
    }

    public function artigo(): BelongsTo
    {
        return $this->belongsTo(Artigo::class);
    }
}

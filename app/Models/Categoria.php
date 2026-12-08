<?php

namespace App\Models;

use Database\Factories\CategoriaFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Categoria extends Model
{
    /** @use HasFactory<CategoriaFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'categorias';

    protected $fillable = [
        'parent_id',
        'nome',
        'slug',
        'foto',
        'conteudo',
        'seo_titulo',
        'seo_descricao',
        'seo_palavras_chave',
    ];

    protected $appends = [
        'url_foto',
    ];

    protected function urlFoto(): Attribute
    {
        return Attribute::get(function (): ?string {
            if ($this->foto === null || $this->foto === '') {
                return null;
            }

            if (str_starts_with($this->foto, 'http://') || str_starts_with($this->foto, 'https://')) {
                return $this->foto;
            }

            if (Storage::disk('public')->exists($this->foto)) {
                return Storage::disk('public')->url($this->foto);
            }

            $base = rtrim((string) config('memorias.legacy_public_url'), '/');

            if ($base === '') {
                return Storage::disk('public')->url($this->foto);
            }

            return str_starts_with($this->foto, '/')
                ? $base.$this->foto
                : $base.'/'.ltrim($this->foto, '/');
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function filhos(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('nome');
    }

    public function artigos(): BelongsToMany
    {
        return $this->belongsToMany(Artigo::class, 'artigo_categoria', 'categoria_id', 'artigo_id');
    }

    public function scopeRaizes(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function ehRaiz(): bool
    {
        return $this->parent_id === null;
    }

    public function ehSubcategoria(): bool
    {
        return $this->parent_id !== null;
    }
}

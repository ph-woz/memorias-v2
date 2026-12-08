<?php

namespace App\Models;

use Database\Factories\TipoArtigoFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class TipoArtigo extends Model
{
    /** @use HasFactory<TipoArtigoFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'tipos_artigos';

    protected $fillable = [
        'nome',
        'nome_lista',
        'nome_artigo',
        'ativo',
    ];

    protected function casts(): array
    {
        return [
            'ativo' => 'boolean',
        ];
    }

    /**
     * Rótulo exibido na página do artigo (ex.: "Original Article"), como no portal legado.
     */
    public function rotuloNoArtigo(): string
    {
        return filled($this->nome_artigo) ? (string) $this->nome_artigo : (string) $this->nome;
    }

    public function artigos(): HasMany
    {
        return $this->hasMany(Artigo::class, 'tipo_artigo_id');
    }

    public function scopeAtivos(Builder $query): Builder
    {
        return $query->where('ativo', true);
    }
}

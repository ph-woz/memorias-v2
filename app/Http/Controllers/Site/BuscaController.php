<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\AreaTematica;
use App\Models\Artigo;
use App\Models\Categoria;
use App\Models\TipoArtigo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BuscaController extends Controller
{
    /** @var array<string, string> */
    private const ORDENACOES = [
        'recentes' => 'Mais recentes',
        'antigos' => 'Mais antigos',
    ];

    public function __invoke(Request $request): View
    {
        $dados = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'volume' => ['nullable', 'integer'],
            'tipo' => ['nullable', 'integer'],
            'area' => ['nullable', 'integer'],
            'ordem' => ['nullable', Rule::in(array_keys(self::ORDENACOES))],
        ]);

        $termo = trim((string) ($dados['q'] ?? ''));
        $filtros = [
            'volume' => isset($dados['volume']) ? (int) $dados['volume'] : null,
            'tipo' => isset($dados['tipo']) ? (int) $dados['tipo'] : null,
            'area' => isset($dados['area']) ? (int) $dados['area'] : null,
        ];
        $ordem = $dados['ordem'] ?? 'recentes';
        $incluirRascunhos = $request->user()?->can('viewAny', Artigo::class) ?? false;

        $artigos = Artigo::query()
            ->when(! $incluirRascunhos, static fn (Builder $query) => $query->publicados())
            ->when($termo !== '', static fn (Builder $query) => $query->buscar($termo))
            ->when($filtros['volume'] !== null, fn (Builder $query) => $query->whereHas(
                'categorias',
                fn (Builder $categorias) => $categorias->whereIn('categorias.id', $this->categoriaComDescendentes($filtros['volume'])),
            ))
            ->when($filtros['tipo'] !== null, static fn (Builder $query) => $query->where('tipo_artigo_id', $filtros['tipo']))
            ->when($filtros['area'] !== null, static fn (Builder $query) => $query->whereHas(
                'areasTematicas',
                static fn (Builder $areas) => $areas->whereKey($filtros['area']),
            ))
            ->with([
                'autores:id,artigo_id,nome,ordem',
                'categorias:id,nome,slug',
            ])
            ->orderBy('publicado_em', $ordem === 'antigos' ? 'asc' : 'desc')
            ->orderBy('id', $ordem === 'antigos' ? 'asc' : 'desc')
            ->paginate(12)
            ->withQueryString();

        return view('site.busca.index', [
            'termo' => $termo,
            'filtros' => $filtros,
            'ordem' => $ordem,
            'ordenacoes' => self::ORDENACOES,
            'filtrando' => $termo !== '' || array_filter($filtros, static fn (?int $valor): bool => $valor !== null) !== [],
            'artigos' => $artigos,
            'incluirRascunhos' => $incluirRascunhos,
            'volumes' => Categoria::query()->raizes()->orderByDesc('id')->get(['id', 'nome']),
            'tipos' => TipoArtigo::query()->whereHas('artigos', static fn (Builder $query) => $query->publicados())->orderBy('nome')->get(['id', 'nome']),
            'areas' => AreaTematica::query()->whereHas('artigos', static fn (Builder $query) => $query->publicados())->orderBy('nome')->get(['id', 'nome']),
        ]);
    }

    /**
     * O volume escolhido e todos os números/seções abaixo dele.
     *
     * @return Collection<int, int>
     */
    private function categoriaComDescendentes(int $categoriaId): Collection
    {
        $ids = collect([$categoriaId]);
        $nivel = collect([$categoriaId]);

        for ($profundidade = 0; $profundidade < 10 && $nivel->isNotEmpty(); $profundidade++) {
            $nivel = Categoria::query()->whereIn('parent_id', $nivel)->pluck('id')->diff($ids);
            $ids = $ids->merge($nivel);
        }

        return $ids->values();
    }
}

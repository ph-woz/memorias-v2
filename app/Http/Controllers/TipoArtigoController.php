<?php

namespace App\Http\Controllers;

use App\Http\Requests\TiposArtigos\StoreTipoArtigoRequest;
use App\Http\Requests\TiposArtigos\UpdateTipoArtigoRequest;
use App\Models\TipoArtigo;
use App\Support\SoftDeleteListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TipoArtigoController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', TipoArtigo::class);

        $busca = $request->string('q')->toString();
        $status = $request->string('status', 'todos')->toString();

        if (! in_array($status, ['excluidos', 'todos', 'ativos', 'desativados'], true)) {
            $status = 'todos';
        }

        $excluidos = $status === 'excluidos';

        $query = TipoArtigo::query()
            ->select([
                'id',
                'nome',
                'ativo',
                'created_at',
                'updated_at',
                'deleted_at',
            ])
            ->when(
                $busca !== '',
                fn ($query) => $query->where('nome', 'like', '%'.$busca.'%'),
            )
            ->when($status === 'ativos', fn ($query) => $query->where('ativo', true))
            ->when($status === 'desativados', fn ($query) => $query->where('ativo', false))
            ->orderBy('nome');

        $tiposArtigos = SoftDeleteListing::apply($query, $excluidos)
            ->paginate(15)
            ->withQueryString();

        return view('tipos-artigos.index', [
            'tiposArtigos' => $tiposArtigos,
            'busca' => $busca,
            'status' => $status,
            'excluidos' => $excluidos,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', TipoArtigo::class);

        return view('tipos-artigos.create');
    }

    public function store(StoreTipoArtigoRequest $request): RedirectResponse
    {
        $this->authorize('create', TipoArtigo::class);

        $tipoArtigo = TipoArtigo::query()->create($request->validated());

        return redirect()
            ->route('tipos_artigos.edit', $tipoArtigo)
            ->with('status', 'tipo-artigo-criado');
    }

    public function edit(TipoArtigo $tipoArtigo): View
    {
        $this->authorize('update', $tipoArtigo);

        return view('tipos-artigos.edit', ['tipoArtigo' => $tipoArtigo]);
    }

    public function update(
        UpdateTipoArtigoRequest $request,
        TipoArtigo $tipoArtigo,
    ): RedirectResponse {
        $tipoArtigo->update($request->validated());

        return redirect()
            ->route('tipos_artigos.edit', $tipoArtigo)
            ->with('status', 'tipo-artigo-atualizado');
    }

    public function destroy(TipoArtigo $tipoArtigo): RedirectResponse
    {
        $this->authorize('delete', $tipoArtigo);

        $tipoArtigo->delete();

        return redirect()
            ->route('tipos_artigos.index')
            ->with('status', 'tipo-artigo-excluido');
    }

    public function restore(TipoArtigo $tipoArtigo): RedirectResponse
    {
        $this->authorize('restore', $tipoArtigo);

        $tipoArtigo->restore();

        return redirect()
            ->route('tipos_artigos.index', ['status' => 'excluidos'])
            ->with('status', 'tipo-artigo-restaurado');
    }
}

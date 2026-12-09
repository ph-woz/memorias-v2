<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Artigo;
use App\Models\ArtigoDocumento;
use App\Models\Categoria;
use App\Models\PalavraChave;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mantém funcionando as URLs públicas do site Joomla (artigos, downloads e keywords),
 * já que IDs de artigos e arquivos foram preservados na migração.
 */
class LegadoController extends Controller
{
    /**
     * /article/{id}/{nome_url} → artigo; /article/{id}?task=artigo.download → arquivo (id do arquivo).
     */
    public function artigo(Request $request, int $legadoId): Response
    {
        if ($request->query('task') === 'artigo.download') {
            return $this->download($legadoId);
        }

        $artigo = Artigo::query()->publicados()->findOrFail($legadoId);

        return redirect()->route('site.artigos.show', $artigo, 301);
    }

    /**
     * /content/{secao}/{id}?task=artigo.download (listagens do legado) e /content/past/{id} (volume).
     */
    public function conteudo(Request $request, string $secao, int $arquivoId): Response
    {
        if ($request->query('task') === 'artigo.download') {
            return $this->download($arquivoId);
        }

        abort_unless($secao === 'past', 404);

        return $this->categoria($secao, 'past', $arquivoId);
    }

    /**
     * /content/past-issues/past/{id} e /content/supplements/supplement/{id}: volumes e suplementos (mesmo id).
     */
    public function categoria(string $secao, string $tipo, int $categoriaId): RedirectResponse
    {
        return redirect()->route('site.categorias.show', Categoria::query()->findOrFail($categoriaId), 301);
    }

    public function keyword(int $palavraChaveId): RedirectResponse
    {
        return redirect()->route('site.busca', ['q' => PalavraChave::query()->findOrFail($palavraChaveId)->nome], 301);
    }

    private function download(int $arquivoId): Response
    {
        $documento = ArtigoDocumento::query()
            ->whereHas('artigo', fn ($artigos) => $artigos->publicados())
            ->findOrFail($arquivoId);

        if (filled($documento->arquivo) && Storage::disk('public')->exists($documento->arquivo)) {
            return Storage::disk('public')->download(
                $documento->arquivo,
                $documento->nome_original ?: basename((string) $documento->arquivo),
            );
        }

        $destino = filled($documento->url) ? (string) $documento->url : $documento->urlLegadoDeDownload();

        // Evita laço quando o domínio do legado já aponta para este servidor.
        abort_if(blank($destino) || parse_url($destino, PHP_URL_HOST) === request()->getHost(), 404);

        return redirect()->away($destino);
    }
}

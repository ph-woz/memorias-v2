<?php

namespace App\Support\Importacao;

/**
 * Reescreve URLs do HTML Joomla: arquivos de mídia (imagens, PDFs…) do legado passam a ser
 * servidos do disco public do novo site em /storage/legado/{mesmo caminho do legado};
 * links para páginas do legado continuam absolutos no domínio do legado.
 */
class ReescreverUrlsMidiaLegado
{
    public const PASTA_LOCAL = 'legado';

    private const EXTENSOES_MIDIA = [
        'jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'svg', 'webp',
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'zip', 'rar', 'txt', 'rtf', 'odt',
        'mp4', 'avi', 'mov', 'wmv', 'mp3', 'wav', 'swf',
    ];

    public function base(): string
    {
        return rtrim((string) config('memorias.legacy_public_url', 'https://memorias.ioc.fiocruz.br'), '/');
    }

    public function html(?string $html): ?string
    {
        if ($html === null || $html === '') {
            return $html;
        }

        $rewritten = preg_replace_callback(
            '/\b(src|href)=([\'"])([^\'"]*)\2/i',
            function (array $match): string {
                $novo = $this->url($match[3]);

                return $novo === null ? $match[0] : $match[1].'='.$match[2].$novo.$match[2];
            },
            $html,
        );

        return is_string($rewritten) ? $rewritten : $html;
    }

    /**
     * Nova URL para um src/href do legado, ou null quando deve ficar como está.
     */
    public function url(string $url): ?string
    {
        $original = trim($url);

        if ($original === '' || preg_match('/^(#|mailto:|tel:|data:|javascript:)/i', $original) === 1) {
            return null;
        }

        $caminho = $this->caminhoNoLegado($original);

        if ($caminho === null) {
            return null;
        }

        if ($this->ehMidia($caminho)) {
            return '/storage/'.self::PASTA_LOCAL.'/'.$caminho;
        }

        if (preg_match('/^https?:/i', $original) === 1) {
            return null;
        }

        return $this->base().'/'.$caminho;
    }

    /**
     * Caminho relativo à raiz do legado (sem "/" inicial, com query/fragmento), ou null se for externo.
     */
    public function caminhoNoLegado(string $url): ?string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (preg_match('#^(?:https?:)?//([^/]+)(/.*)?$#i', $url, $partes) === 1) {
            $host = strtolower($partes[1]);
            $hostLegado = strtolower((string) parse_url($this->base(), PHP_URL_HOST));

            if ($host !== $hostLegado && $host !== 'www.'.$hostLegado) {
                return null;
            }

            $url = $partes[2] ?? '/';
        }

        $url = (string) preg_replace('#^(?:\./|\.\./)+#', '', $url);
        $url = ltrim($url, '/');

        if ($url === '' || str_starts_with($url, 'storage/'.self::PASTA_LOCAL.'/')) {
            return null;
        }

        return $url;
    }

    public function ehMidia(string $caminho): bool
    {
        $semQuery = (string) preg_replace('/[?#].*$/', '', $caminho);

        if (str_starts_with($semQuery, 'images/') || str_starts_with($semQuery, 'media/')) {
            return pathinfo($semQuery, PATHINFO_EXTENSION) !== '';
        }

        return in_array(strtolower(pathinfo($semQuery, PATHINFO_EXTENSION)), self::EXTENSOES_MIDIA, true)
            && ! str_contains($semQuery, 'index.php');
    }

    /**
     * Arquivos locais (relativos ao disco public) referenciados no HTML já reescrito.
     *
     * @return list<string>
     */
    public function arquivosLocais(?string $html): array
    {
        if ($html === null || $html === '') {
            return [];
        }

        preg_match_all('#\b(?:src|href)=[\'"]/storage/('.self::PASTA_LOCAL.'/[^\'"]+)[\'"]#i', $html, $encontrados);

        return array_values(array_unique(array_map(
            fn (string $caminho): string => $this->caminhoEmDisco($caminho),
            $encontrados[1],
        )));
    }

    /**
     * "legado/images/a%20b.jpg#f1" → "legado/images/a b.jpg".
     */
    public function caminhoEmDisco(string $caminhoUrl): string
    {
        $semQuery = (string) preg_replace('/[?#].*$/', '', $caminhoUrl);

        return rawurldecode(html_entity_decode($semQuery, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * URL de origem no legado para um arquivo salvo em "legado/…".
     */
    public function urlDeOrigem(string $caminhoEmDisco): string
    {
        $relativo = substr($caminhoEmDisco, strlen(self::PASTA_LOCAL) + 1);

        return $this->base().'/'.implode('/', array_map('rawurlencode', explode('/', $relativo)));
    }

    public function caminho(?string $caminho): ?string
    {
        if ($caminho === null || trim($caminho) === '') {
            return $caminho;
        }

        $relativo = $this->caminhoNoLegado($caminho);

        if ($relativo === null) {
            return trim($caminho);
        }

        return self::PASTA_LOCAL.'/'.$this->caminhoEmDisco($relativo);
    }
}

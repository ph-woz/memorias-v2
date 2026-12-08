<?php

return [

    /*
    |--------------------------------------------------------------------------
    | URL pública do site legado (Joomla)
    |--------------------------------------------------------------------------
    |
    | Usada para abrir documentos importados cujo arquivo ainda não existe
    | em storage/app/public (importação só gravou o caminho).
    |
    */

    'legacy_public_url' => rtrim((string) env('MEMORIAS_LEGACY_PUBLIC_URL', 'https://memorias.ioc.fiocruz.br'), '/'),

];

<?php

namespace App\Exceptions;

use RuntimeException;

class ImportacaoArtigoCanceladaException extends RuntimeException
{
    public function __construct(string $message = 'A importação do artigo foi cancelada.')
    {
        parent::__construct($message);
    }
}

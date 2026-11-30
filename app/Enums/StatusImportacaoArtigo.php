<?php

namespace App\Enums;

enum StatusImportacaoArtigo: string
{
    case Pendente = 'pendente';
    case Processando = 'processando';
    case Concluida = 'concluida';
    case Falhou = 'falhou';
    case Cancelada = 'cancelada';

    public function label(): string
    {
        return match ($this) {
            self::Pendente => __('Pendente'),
            self::Processando => __('Processando'),
            self::Concluida => __('Concluída'),
            self::Falhou => __('Falhou'),
            self::Cancelada => __('Cancelada'),
        };
    }

    public function estaFinalizada(): bool
    {
        return $this === self::Concluida
            || $this === self::Falhou
            || $this === self::Cancelada;
    }

    public function podeSerCancelada(): bool
    {
        return $this === self::Pendente || $this === self::Processando;
    }
}

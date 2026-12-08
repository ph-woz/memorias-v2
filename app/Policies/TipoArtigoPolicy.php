<?php

namespace App\Policies;

use App\Models\TipoArtigo;
use App\Models\User;

class TipoArtigoPolicy
{
    public function viewAny(User $usuario): bool
    {
        return true;
    }

    public function view(User $usuario, TipoArtigo $tipoArtigo): bool
    {
        return true;
    }

    public function create(User $usuario): bool
    {
        return true;
    }

    public function update(User $usuario, TipoArtigo $tipoArtigo): bool
    {
        return true;
    }

    public function delete(User $usuario, TipoArtigo $tipoArtigo): bool
    {
        return true;
    }

    public function restore(User $usuario, TipoArtigo $tipoArtigo): bool
    {
        return true;
    }
}

<?php

declare(strict_types=1);

namespace App\Auth;

use App\Support\ClaveHeredada;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Provider Eloquent de la sesión (RF-AUT-01/02; el filtro `activo` lo pone AppServiceProvider). Además
 * acepta una vez la clave de una cuenta importada del sistema anterior (RF-SIS-10): al ingresar,
 * `rehash_on_login` la guarda con Argon2id, porque el hasher la ve como un hash que debe rehacerse.
 */
final class UsuariosActivosProvider extends EloquentUserProvider
{
    /**
     * @param  array<string, mixed>  $credentials
     */
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $hash = $user->getAuthPassword();
        $clave = $credentials['password'] ?? null;

        if (is_string($clave) && ClaveHeredada::esHeredada($hash)) {
            return ClaveHeredada::verificar($clave, $hash);
        }

        return parent::validateCredentials($user, $credentials);
    }
}

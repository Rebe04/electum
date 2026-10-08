<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Rol;
use App\Exceptions\ErrorNegocio;
use App\Models\Usuario;
use App\Rules\CodigoUsuario;

/**
 * Códigos de usuario por rol: L-001, C-001, A-001, T-001 (RF-USU-01, usuarios.js:15).
 */
final class Codigos
{
    /**
     * Siguiente código = mayor sufijo numérico con ese prefijo + 1, con 3 dígitos.
     *
     * @param  list<string>  $extra  códigos del mismo lote (carga masiva) aún sin guardar
     */
    public static function siguiente(Rol $rol, array $extra = []): string
    {
        $prefijo = $rol->prefijo().'-';
        $maximo = 0;

        $codigos = Usuario::query()
            ->whereRaw('upper(codigo) LIKE ?', [$prefijo.'%'])
            ->pluck('codigo')
            ->concat($extra);

        foreach ($codigos as $codigo) {
            $codigo = (string) $codigo;
            $numero = self::parseInt(substr($codigo, strlen($prefijo)));

            if ($numero !== null && str_starts_with(strtoupper($codigo), $prefijo) && $numero > $maximo) {
                $maximo = $numero;
            }
        }

        return sprintf('%s%03d', $prefijo, $maximo + 1);
    }

    /**
     * Código ingresado en mayúsculas, o error con el mensaje del legado (usuarios.js:26).
     *
     * @throws ErrorNegocio
     */
    public static function validar(mixed $valor): string
    {
        $codigo = CodigoUsuario::normalizar($valor);

        if (! preg_match('/^[A-Z0-9][A-Z0-9-]{0,19}$/', $codigo)) {
            throw new ErrorNegocio('El código solo puede tener letras, números y guiones (máximo 20).');
        }

        return $codigo;
    }

    /** parseInt(x, 10) de JavaScript: dígitos iniciales (con signo opcional) o null si no hay. */
    private static function parseInt(string $texto): ?int
    {
        return preg_match('/^\s*([+-]?\d+)/', $texto, $m) ? (int) $m[1] : null;
    }
}

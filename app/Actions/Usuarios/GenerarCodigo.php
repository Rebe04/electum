<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Models\Usuario;

/**
 * Siguiente código de usuario por rol: L-001, C-001, A-001, T-001 (RF-USU-01).
 */
final class GenerarCodigo
{
    /**
     * Mayor sufijo numérico con el prefijo del rol + 1, con 3 dígitos.
     *
     * @param  list<string>  $reservados  códigos del mismo lote (carga masiva) aún sin guardar
     */
    public function handle(Rol $rol, array $reservados = []): string
    {
        $prefijo = $rol->prefijo();

        // También el usuario de ingreso: conserva el código original aunque el código cambie (RF-USU-05).
        $maximo = (int) Usuario::query()
            ->selectRaw(
                "max(greatest((regexp_match(upper(codigo), '^' || ? || '-(\\d+)'))[1]::bigint, (regexp_match(upper(usuario), '^' || ? || '-(\\d+)'))[1]::bigint)) as maximo",
                [$prefijo, $prefijo],
            )
            ->value('maximo');

        foreach ($reservados as $codigo) {
            if (preg_match('/^'.preg_quote($prefijo, '/').'-(\d+)/i', $codigo, $m)) {
                $maximo = max($maximo, (int) $m[1]);
            }
        }

        return sprintf('%s-%03d', $prefijo, $maximo + 1);
    }
}

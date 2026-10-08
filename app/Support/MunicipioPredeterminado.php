<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ConfiguracionInvalida;
use App\Models\Municipio;

/**
 * MUNICIPIO_PREDETERMINADO ("Departamento/Municipio") resuelto contra la tabla municipios
 * (RN-13, legacy/referenciados-app/server/db.js:120).
 */
final class MunicipioPredeterminado
{
    public static function valor(): string
    {
        $valor = config('campana.municipio_predeterminado');

        return is_string($valor) ? $valor : '';
    }

    /**
     * @throws ConfiguracionInvalida si no existe
     */
    public static function municipio(): Municipio
    {
        $partes = array_map('trim', explode('/', self::valor()));

        $municipio = isset($partes[1])
            ? Municipio::query()->where('departamento', $partes[0])->where('nombre', $partes[1])->first()
            : null;

        if ($municipio === null) {
            throw new ConfiguracionInvalida(sprintf(
                'MUNICIPIO_PREDETERMINADO "%s" no existe. Use el formato "Departamento/Municipio", por ejemplo "Meta/San Martín".',
                self::valor(),
            ));
        }

        return $municipio;
    }

    /**
     * @throws ConfiguracionInvalida si no existe
     */
    public static function id(): int
    {
        return self::municipio()->id;
    }
}

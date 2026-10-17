<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ReferidosImportados;
use App\Models\Auditoria;

/**
 * Una sola entrada por importación (RF-IMP-06): "{n} registros desde {archivo} a nombre de
 * {código} ({e} con error, {d} duplicados marcados|omitidos)". Los registros guardados en bloque no
 * pasan por ReferidoObserver.
 */
final class AuditarImportaciones
{
    public function handleReferidosImportados(ReferidosImportados $event): void
    {
        Auditoria::registrar($event->usuario, 'importacion', __('importacion.auditoria', [
            'n' => $event->guardados,
            // El nombre lo escribe quien sube el archivo: sin caracteres de control y corto.
            'archivo' => mb_substr((string) preg_replace('/\p{Cc}/u', '', $event->archivo), 0, 120),
            'codigo' => $event->lider->codigo,
            'errores' => $event->conError,
            'duplicados' => $event->duplicados,
            'como' => __($event->duplicadosMarcados ? 'importacion.marcados' : 'importacion.omitidos'),
        ]));
    }
}

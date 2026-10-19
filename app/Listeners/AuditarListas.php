<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\CandidatosAgregados;
use App\Events\ListaAgregada;
use App\Events\PuestosImportados;
use App\Models\Auditoria;

/**
 * Auditoría de las cargas en bloque de listas y candidatos (RF-LIS-02, RF-LIS-06) y de la carga de
 * puestos desde Excel (RF-LIS-08). Los cambios
 * y bajas los auditan App\Observers\ListaObserver y App\Observers\CandidatoObserver.
 */
final class AuditarListas
{
    public function handleListaAgregada(ListaAgregada $event): void
    {
        Auditoria::registrar($event->usuario, 'lista_agregada', "{$event->catalogo}: {$event->creados} nuevos");
    }

    public function handleCandidatosAgregados(CandidatosAgregados $event): void
    {
        Auditoria::registrar($event->usuario, 'candidatos_agregados', "{$event->creados} nuevos");
    }

    public function handlePuestosImportados(PuestosImportados $event): void
    {
        Auditoria::registrar($event->usuario, 'puestos_importados', __('listas.importar.auditoria', [
            'creados' => $event->creados,
            'actualizados' => $event->actualizados,
            'archivo' => $event->archivo,
            'errores' => $event->conError,
        ]));
    }
}

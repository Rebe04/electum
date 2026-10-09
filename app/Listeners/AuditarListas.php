<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ListaAgregada;
use App\Models\Auditoria;

/**
 * Auditoría de las cargas en bloque de listas (RF-LIS-02). Los cambios y bajas los audita
 * App\Observers\ListaObserver.
 */
final class AuditarListas
{
    public function handleListaAgregada(ListaAgregada $event): void
    {
        Auditoria::registrar($event->usuario, 'lista_agregada', "{$event->catalogo}: {$event->creados} nuevos");
    }
}

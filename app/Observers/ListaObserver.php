<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Responsabilidad;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Auditoría de cambios y bajas de los catálogos (RF-LIS-03, RF-LIS-04). Las altas en bloque
 * se auditan con el evento ListaAgregada (una fila por carga, no por elemento).
 */
final class ListaObserver
{
    public function __construct(private readonly Request $request) {}

    /** `{catálogo} "{nombre}"[ → "{nuevo}"][ activado|desactivado][ mesas: {antes} → {después}]`. */
    public function updated(Puesto|Barrio|Responsabilidad $elemento): void
    {
        $detalle = sprintf('%s "%s"', $elemento->getTable(), $elemento->getOriginal('nombre'));

        if ($elemento->wasChanged('nombre')) {
            $detalle .= sprintf(' → "%s"', $elemento->nombre);
        }

        if ($elemento->wasChanged('activo')) {
            $detalle .= $elemento->activo ? ' activado' : ' desactivado';
        }

        if ($elemento instanceof Puesto && $elemento->wasChanged('mesas')) {
            $detalle .= sprintf(' mesas: %s → %s', $elemento->getOriginal('mesas') ?? '—', $elemento->mesas ?? '—');
        }

        Auditoria::registrar($this->usuario(), 'lista_editada', $detalle);
    }

    public function deleted(Puesto|Barrio|Responsabilidad $elemento): void
    {
        Auditoria::registrar($this->usuario(), 'lista_eliminada', sprintf('%s "%s"', $elemento->getTable(), $elemento->nombre));
    }

    private function usuario(): ?Usuario
    {
        $usuario = $this->request->user();

        return $usuario instanceof Usuario ? $usuario : null;
    }
}

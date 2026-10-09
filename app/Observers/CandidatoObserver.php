<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Auditoria;
use App\Models\Candidato;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Auditoría de cambios y bajas de candidatos (RF-LIS-06). Al mover uno, el vecino se guarda sin
 * eventos (MoverCandidato): queda una sola fila por movimiento.
 */
final class CandidatoObserver
{
    public function __construct(private readonly Request $request) {}

    /** `"{nombre}"[ → "{nuevo}"][ activado|desactivado][ subido|bajado]`. */
    public function updated(Candidato $candidato): void
    {
        $detalle = sprintf('"%s"', $candidato->getOriginal('nombre'));

        if ($candidato->wasChanged('nombre')) {
            $detalle .= sprintf(' → "%s"', $candidato->nombre);
        }

        if ($candidato->wasChanged('activo')) {
            $detalle .= $candidato->activo ? ' activado' : ' desactivado';
        }

        if ($candidato->wasChanged('orden')) {
            $detalle .= $candidato->orden < $candidato->getOriginal('orden') ? ' subido' : ' bajado';
        }

        Auditoria::registrar($this->usuario(), 'candidato_editado', $detalle);
    }

    public function deleted(Candidato $candidato): void
    {
        Auditoria::registrar($this->usuario(), 'candidato_eliminado', sprintf('"%s"', $candidato->nombre));
    }

    private function usuario(): ?Usuario
    {
        $usuario = $this->request->user();

        return $usuario instanceof Usuario ? $usuario : null;
    }
}

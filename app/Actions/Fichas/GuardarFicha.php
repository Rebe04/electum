<?php

declare(strict_types=1);

namespace App\Actions\Fichas;

use App\Events\FichaModificada;
use App\Models\Usuario;

/** Guarda la ficha del líder (RF-FIC-03): sus datos, la fecha de actualización y la auditoría. */
final class GuardarFicha
{
    /**
     * @param  array{nombre: string, cedula: string, telefono: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string|null, barrio_id: int|null, barrio_texto: string|null, autorizacion_datos: bool}  $datos
     */
    public function handle(Usuario $por, Usuario $lider, array $datos): void
    {
        $lider->forceFill([...$datos, 'ficha_actualizada' => now()])->save();

        FichaModificada::dispatch($por, $lider, 'ficha_actualizada');
    }
}

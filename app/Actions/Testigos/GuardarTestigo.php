<?php

declare(strict_types=1);

namespace App\Actions\Testigos;

use App\Events\TestigoAuditado;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\MesasParser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea o edita un testigo (RF-TES-04) y devuelve los avisos no bloqueantes de RF-TES-02: por cada
 * otro testigo activo del mismo puesto con mesas en común.
 */
final class GuardarTestigo
{
    /**
     * @param  array{nombre_completo: string, cedula: string, telefono: string, correo: string|null, puesto_id: int, responsabilidad_id: int, mesas: list<int>|null, observaciones: string|null}  $datos
     * @return list<string> avisos de mesas
     *
     * @throws ValidationException si otra alta con la misma cédula se guardó a la vez
     */
    public function handle(Usuario $por, ?Testigo $testigo, array $datos): array
    {
        $accion = $testigo === null ? 'testigo_registrado' : 'testigo_editado';

        try {
            // En una transacción: si el índice único rechaza la cédula, solo se deshace este guardado.
            $testigo = DB::transaction(function () use ($por, $testigo, $datos): Testigo {
                if ($testigo === null) {
                    return Testigo::query()->create([...$datos, 'registrado_por' => $por->id, 'activo' => true]);
                }

                $testigo->update([...$datos, 'actualizado_en' => now(), 'actualizado_por' => $por->id]);

                return $testigo;
            });
        } catch (UniqueConstraintViolationException) {
            // Otro registro con la misma cédula entró en ese instante: el índice único lo impide.
            throw ValidationException::withMessages(['cedula' => __('validation.unique', ['attribute' => __('testigos.columnas.cedula')])]);
        }

        TestigoAuditado::dispatch($por, $accion, __('testigos.detalle', ['id' => $testigo->id, 'cedula' => $testigo->cedula]));

        return $this->avisos($testigo);
    }

    /** @return list<string> */
    private function avisos(Testigo $testigo): array
    {
        if ($testigo->mesas === null || $testigo->mesas === []) {
            return [];
        }

        $avisos = [];
        $otros = Testigo::query()->activos()->where('puesto_id', $testigo->puesto_id)->whereKeyNot($testigo->id)
            ->whereNotNull('mesas')->orderBy('nombre_completo')->get(['nombre_completo', 'mesas']);

        foreach ($otros as $otro) {
            $comunes = array_values(array_intersect($testigo->mesas, $otro->mesas ?? []));

            if ($comunes !== []) {
                $avisos[] = __('testigos.aviso_mesas', ['mesas' => MesasParser::escribir($comunes), 'nombre' => $otro->nombre_completo]);
            }
        }

        return $avisos;
    }
}

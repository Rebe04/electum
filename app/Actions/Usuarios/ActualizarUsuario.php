<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Events\UsuarioEditado;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edición de un usuario (RF-USU-05): el usuario de ingreso no cambia; un coordinador degradado
 * libera a sus líderes; un encuestador que cambia de rol deja sus barrios asignados en consultas;
 * desactivar borra sus sesiones; siempre queda un administrador activo.
 * Quitar el coordinador de un líder es enviar `coordinador_id` nulo; si no se envía, se conserva.
 */
final class ActualizarUsuario
{
    public function __construct(private readonly CerrarSesiones $cerrarSesiones) {}

    /** @param  array{rol?: Rol, nombre?: string, codigo?: string|null, telefono?: string|null, correo?: string|null, coordinador_id?: int|null, activo?: bool}  $datos */
    public function handle(Usuario $quien, Usuario $usuario, array $datos): void
    {
        try {
            $this->guardar($quien, $usuario, $datos);
        } catch (UniqueConstraintViolationException) {
            // Otra edición simultánea se quedó con el código (índice único).
            throw ValidationException::withMessages(['codigo' => __('usuarios.codigo_repetido', ['codigo' => $usuario->codigo])]);
        }
    }

    /** @param  array{rol?: Rol, nombre?: string, codigo?: string|null, telefono?: string|null, correo?: string|null, coordinador_id?: int|null, activo?: bool}  $datos */
    private function guardar(Usuario $quien, Usuario $usuario, array $datos): void
    {
        DB::transaction(function () use ($quien, $usuario, $datos): void {
            $antes = $this->resumen($usuario);
            $eraCoordinador = $usuario->rol === Rol::Coordinador;
            $eraEncuestador = $usuario->rol === Rol::Encuestador;

            $usuario->fill(array_filter([
                'codigo' => $datos['codigo'] ?? null,
                'nombre' => $datos['nombre'] ?? null,
                'rol' => $datos['rol'] ?? null,
                'activo' => $datos['activo'] ?? null,
            ], fn (mixed $valor): bool => $valor !== null));

            if (array_key_exists('telefono', $datos)) {
                $usuario->telefono = $datos['telefono'];
            }

            if (array_key_exists('correo', $datos)) {
                $usuario->correo = $datos['correo'];
            }

            if ($usuario->rol !== Rol::Lider) {
                $usuario->coordinador_id = null;
            } elseif (array_key_exists('coordinador_id', $datos)) {
                $usuario->coordinador_id = $datos['coordinador_id'];
            }

            $this->conservarUnAdministrador($usuario);
            $usuario->save();

            // Un encuestador sin respuestas que cambia de rol deja sus barrios asignados en las
            // consultas (RF-CON-05): no tienen datos y ya no podría usarlos.
            if ($eraEncuestador && $usuario->rol !== Rol::Encuestador) {
                $usuario->asignacionesConsulta()->delete();
            }

            if ($eraCoordinador && $usuario->rol !== Rol::Coordinador) {
                Usuario::query()->where('coordinador_id', $usuario->id)->update(['coordinador_id' => null]);
            }

            if ($usuario->wasChanged('activo') && ! $usuario->activo) {
                $this->cerrarSesiones->handle($usuario);
            }

            UsuarioEditado::dispatch($quien, $this->detalle($antes['codigo'], $antes, $this->resumen($usuario)));
        });
    }

    /** Debe quedar al menos un administrador activo (el soporte cuenta, RN-20). */
    private function conservarUnAdministrador(Usuario $usuario): void
    {
        $dejaDeSerAdminActivo = $usuario->getOriginal('rol') === Rol::Admin && $usuario->getOriginal('activo') === true
            && ($usuario->rol !== Rol::Admin || ! $usuario->activo);

        if (! $dejaDeSerAdminActivo) {
            return;
        }

        $otro = Usuario::query()->deRol(Rol::Admin)->activos()->whereKeyNot($usuario->id)->lockForUpdate()->value('id');

        if ($otro === null) {
            throw ValidationException::withMessages([
                $usuario->rol !== Rol::Admin ? 'rol' : 'activo' => __('usuarios.ultimo_admin'),
            ]);
        }
    }

    /** @return array{codigo: string, rol: string, coordinador: string, estado: string, nombre: string, telefono: string} */
    private function resumen(Usuario $usuario): array
    {
        $coordinador = $usuario->coordinador_id === null
            ? null
            : Usuario::query()->whereKey($usuario->coordinador_id)->value('codigo');

        return [
            'codigo' => $usuario->codigo,
            'rol' => $usuario->rol->etiqueta(),
            'coordinador' => is_string($coordinador) ? $coordinador : '—',
            'estado' => __($usuario->activo ? 'usuarios.detalle.activo' : 'usuarios.detalle.inactivo'),
            'nombre' => $usuario->nombre,
            'telefono' => $usuario->telefono ?? '—',
            'correo' => $usuario->correo ?? '—',
        ];
    }

    /**
     * "{código anterior}: campo: antes → después; …" en el orden de la spec, o "{código}: sin cambios".
     *
     * @param  array<string, string>  $antes
     * @param  array<string, string>  $despues
     */
    private function detalle(string $codigo, array $antes, array $despues): string
    {
        $cambios = [];

        foreach ($antes as $campo => $valor) {
            if ($valor !== $despues[$campo]) {
                $cambios[] = sprintf('%s: %s → %s', __("usuarios.detalle.{$campo}"), $valor, $despues[$campo]);
            }
        }

        return $codigo.': '.($cambios === [] ? __('usuarios.detalle.sin_cambios') : implode('; ', $cambios));
    }
}

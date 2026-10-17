<?php

declare(strict_types=1);

namespace App\Actions\Testigos;

use App\Actions\Usuarios\CerrarSesiones;
use App\Actions\Usuarios\GenerarClaveTemporal;
use App\Actions\Usuarios\GenerarCodigo;
use App\Enums\Rol;
use App\Events\TestigoAuditado;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Da o restablece el acceso de un testigo a la app (RF-TES-06): sin usuario crea uno `T-###`; con
 * usuario genera una clave temporal nueva, lo activa, lo desbloquea, sincroniza nombre y teléfono y
 * cierra sus sesiones. Un testigo retirado no recibe acceso.
 */
final class DarAccesoTestigo
{
    private const int INTENTOS = 3;

    public function __construct(
        private readonly GenerarClaveTemporal $generarClave,
        private readonly GenerarCodigo $generarCodigo,
        private readonly CerrarSesiones $cerrarSesiones,
    ) {}

    /**
     * @return array{usuario: Usuario, clave: string, nuevo: bool}
     *
     * @throws ValidationException si el testigo está retirado
     */
    public function handle(Usuario $por, Testigo $testigo): array
    {
        if (! $testigo->activo) {
            throw ValidationException::withMessages(['testigo' => __('testigos.retirado_sin_acceso')]);
        }

        $clave = $this->generarClave->handle();
        $usuario = $testigo->usuario()->first();

        if ($usuario !== null) {
            $usuario->forceFill([
                'password' => $clave, 'cambiar_clave' => true, 'activo' => true,
                'nombre' => $testigo->nombre_completo, 'telefono' => $testigo->telefono,
            ])->save();
            LoginRequest::desbloquear($usuario->usuario);
            $this->cerrarSesiones->handle($usuario);
            TestigoAuditado::dispatch($por, 'clave_restablecida', __('testigos.clave_restablecida', ['usuario' => $usuario->usuario]));

            return ['usuario' => $usuario, 'clave' => $clave, 'nuevo' => false];
        }

        $usuario = $this->crearUsuario($testigo, $clave);
        TestigoAuditado::dispatch($por, 'acceso_testigo_creado', __('testigos.acceso_creado', ['codigo' => $usuario->codigo, 'id' => $testigo->id]));

        return ['usuario' => $usuario, 'clave' => $clave, 'nuevo' => true];
    }

    /** Siguiente `T-###`; si otro alta tomó el código a la vez, se intenta con el siguiente. */
    private function crearUsuario(Testigo $testigo, string $clave): Usuario
    {
        for ($intento = 1; ; $intento++) {
            $codigo = $this->generarCodigo->handle(Rol::Testigo);

            try {
                return DB::transaction(function () use ($testigo, $clave, $codigo): Usuario {
                    $usuario = Usuario::query()->create([
                        'codigo' => $codigo, 'usuario' => $codigo, 'nombre' => $testigo->nombre_completo,
                        'telefono' => $testigo->telefono, 'rol' => Rol::Testigo, 'password' => $clave,
                        'activo' => true, 'cambiar_clave' => true,
                    ]);
                    $testigo->update(['usuario_id' => $usuario->id]);

                    return $usuario;
                });
            } catch (UniqueConstraintViolationException $e) {
                if ($intento >= self::INTENTOS) {
                    throw $e;
                }
            }
        }
    }
}

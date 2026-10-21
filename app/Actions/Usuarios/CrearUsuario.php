<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Events\UsuarioCreado;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta individual (RF-USU-03): el usuario de ingreso es el código; clave temporal que se
 * muestra una sola vez y cambio obligatorio en el primer ingreso.
 */
final class CrearUsuario
{
    /** Reintentos si otra alta toma el mismo código automático al mismo tiempo. */
    private const int INTENTOS = 3;

    public function __construct(
        private readonly GenerarCodigo $generarCodigo,
        private readonly GenerarClaveTemporal $generarClave,
    ) {}

    /**
     * @param  array{rol: Rol, nombre: string, codigo: string|null, telefono: string|null, correo?: string|null, coordinador_id: int|null}  $datos
     * @param  array{cedula: string, municipio_id: int, puesto_id: int|null, puesto_texto: string|null, mesa: string, barrio_id: int|null, barrio_texto: string|null, autorizacion_datos: bool}|null  $ficha  líder o coordinador (RF-USU-03)
     * @return array{usuario: Usuario, clave: string}
     */
    public function handle(Usuario $quien, array $datos, ?array $ficha = null): array
    {
        $clave = $this->generarClave->handle();

        for ($intento = 1; ; $intento++) {
            $codigo = $datos['codigo'] ?? $this->generarCodigo->handle($datos['rol']);

            try {
                $usuario = DB::transaction(fn (): Usuario => Usuario::query()->create([
                    'codigo' => $codigo,
                    'usuario' => $codigo,
                    'nombre' => $datos['nombre'],
                    'telefono' => $datos['telefono'],
                    'correo' => $datos['correo'] ?? null,
                    'rol' => $datos['rol'],
                    'coordinador_id' => $datos['rol'] === Rol::Lider ? $datos['coordinador_id'] : null,
                    'password' => $clave,
                    'activo' => true,
                    'cambiar_clave' => true,
                    ...($ficha === null ? [] : [...$ficha, 'ficha_actualizada' => now()]),
                ]));
            } catch (UniqueConstraintViolationException $e) {
                // Otra alta tomó la misma cédula entre la validación y el insert.
                if ($ficha !== null && str_contains($e->getMessage(), 'usuarios_cedula_unique')) {
                    throw ValidationException::withMessages(['cedula' => __('validation.unique', ['attribute' => __('validation.attributes.cedula')])]);
                }

                if ($datos['codigo'] !== null || $intento >= self::INTENTOS) {
                    throw ValidationException::withMessages(['codigo' => __('usuarios.codigo_repetido', ['codigo' => $codigo])]);
                }

                continue;
            }

            UsuarioCreado::dispatch($quien, $usuario);

            return ['usuario' => $usuario, 'clave' => $clave];
        }
    }
}

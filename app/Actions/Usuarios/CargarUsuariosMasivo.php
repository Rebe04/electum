<?php

declare(strict_types=1);

namespace App\Actions\Usuarios;

use App\Enums\Rol;
use App\Events\UsuariosImportados;
use App\Models\Usuario;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Alta de las líneas válidas de una carga masiva (RF-USU-04): todas en una transacción o
 * ninguna; el usuario de ingreso es el código y cada uno recibe su clave temporal.
 *
 * @phpstan-type LineaCarga array{linea: int, rol: Rol, codigo: string, automatico: bool, nombre: string, telefono: string|null, coordinador_id: int|null}
 */
final class CargarUsuariosMasivo
{
    /** Reintentos si otra alta toma un código automático al mismo tiempo. */
    private const int INTENTOS = 3;

    /** Argon2id al mínimo de OWASP para las claves temporales del lote (ADR-09). */
    private const int MEMORIA_KIB = 19456;

    private const int PASADAS = 2;

    public function __construct(
        private readonly GenerarCodigo $generarCodigo,
        private readonly GenerarClaveTemporal $generarClave,
    ) {}

    /**
     * @param  list<LineaCarga>  $lineas
     * @return list<array{codigo: string, nombre: string, rol: string, usuario: string, clave: string}>
     */
    public function handle(Usuario $quien, array $lineas): array
    {
        $claves = array_map(fn (): string => $this->generarClave->handle(), $lineas);
        $cifradas = array_map($this->cifrar(...), $claves);

        for ($intento = 1; ; $intento++) {
            try {
                $usuarios = DB::transaction(fn (): array => array_map(
                    fn (array $linea, string $cifrada): Usuario => Usuario::query()->create([
                        'codigo' => $linea['codigo'],
                        'usuario' => $linea['codigo'],
                        'nombre' => $linea['nombre'],
                        'telefono' => $linea['telefono'],
                        'rol' => $linea['rol'],
                        'coordinador_id' => $linea['rol'] === Rol::Lider ? $linea['coordinador_id'] : null,
                        'password' => $cifrada,
                        'activo' => true,
                        'cambiar_clave' => true,
                    ]),
                    $lineas,
                    $cifradas,
                ));
            } catch (UniqueConstraintViolationException $e) {
                if ($intento >= self::INTENTOS) {
                    throw ValidationException::withMessages(['lineas' => __('usuarios.carga.choque')]);
                }

                $lineas = $this->recalcularAutomaticos($lineas);

                continue;
            }

            UsuariosImportados::dispatch($quien, count($usuarios));

            return array_map(fn (Usuario $u, string $clave): array => [
                'codigo' => $u->codigo,
                'nombre' => $u->nombre,
                'rol' => $u->rol->etiqueta(),
                'usuario' => $u->usuario,
                'clave' => $clave,
            ], $usuarios, $claves);
        }
    }

    /**
     * Cifrado de una clave temporal a costo reducido, nunca por encima de la configuración: son
     * aleatorias, de un solo uso y se vuelven a cifrar a costo completo al ingresar (rehash_on_login).
     */
    private function cifrar(string $clave): string
    {
        return Hash::make($clave, [
            'memory' => min(self::MEMORIA_KIB, (int) config('hashing.argon.memory')),
            'time' => min(self::PASADAS, (int) config('hashing.argon.time')),
        ]);
    }

    /**
     * Nuevos códigos automáticos tras un choque, reservando los códigos escritos del lote.
     *
     * @param  list<LineaCarga>  $lineas
     * @return list<LineaCarga>
     */
    private function recalcularAutomaticos(array $lineas): array
    {
        $reservados = array_column(array_filter($lineas, fn (array $l): bool => ! $l['automatico']), 'codigo');

        foreach ($lineas as $i => $linea) {
            if ($linea['automatico']) {
                $lineas[$i]['codigo'] = $reservados[] = $this->generarCodigo->handle($linea['rol'], $reservados);
            }
        }

        return $lineas;
    }
}

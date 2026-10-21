<?php

declare(strict_types=1);

namespace App\Actions\Almacen;

use App\Enums\PersonaAlmacen;
use App\Events\AlmacenAuditado;
use App\Models\MovimientoAlmacen;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Almacen\PersonaEnAlmacen;

/**
 * Busca a quien recibe o devuelve por su cédula exacta (RF-ALM-05): un usuario activo con ficha,
 * un referido activo (el registro más antiguo) o alguien que ya tuvo movimientos (con los datos
 * del último, como persona externa). Nunca lista ni busca por nombre.
 */
final class BuscarPersona
{
    public function handle(string $cedula): ?PersonaEnAlmacen
    {
        $usuario = Usuario::query()->activos()->where('cedula', $cedula)->where('soporte', false)->first();

        if ($usuario !== null) {
            return new PersonaEnAlmacen(
                tipo: PersonaAlmacen::Usuario, cedula: $cedula, nombre: $usuario->nombre,
                municipioId: $usuario->municipio_id, barrioId: $usuario->barrio_id, barrioTexto: $usuario->barrio_texto,
                usuarioId: $usuario->id, rol: $usuario->rol->etiqueta(),
            );
        }

        $referido = Referido::query()->activos()->where('cedula', $cedula)->orderBy('id')->first();

        if ($referido !== null) {
            return new PersonaEnAlmacen(
                tipo: PersonaAlmacen::Referido, cedula: $cedula, nombre: $referido->nombre_completo,
                municipioId: $referido->municipio_id, barrioId: $referido->barrio_id, barrioTexto: $referido->barrio_texto,
                referidoId: $referido->id,
            );
        }

        $anterior = MovimientoAlmacen::query()->where('cedula', $cedula)->latest('id')->first();

        return $anterior === null ? null : new PersonaEnAlmacen(
            tipo: PersonaAlmacen::Externa, cedula: $cedula, nombre: (string) $anterior->nombre, telefono: $anterior->telefono,
            municipioId: $anterior->municipio_id, barrioId: $anterior->barrio_id, barrioTexto: $anterior->barrio_texto,
        );
    }

    /** La búsqueda desde la pantalla, que queda en la auditoría (`almacen_cedula`). */
    public function auditada(Usuario $quien, string $cedula): ?PersonaEnAlmacen
    {
        $persona = $this->handle($cedula);
        $codigo = $persona?->usuarioId === null ? null : Usuario::query()->whereKey($persona->usuarioId)->value('codigo');

        AlmacenAuditado::dispatch($quien, 'almacen_cedula', match ($persona?->tipo) {
            PersonaAlmacen::Usuario => __('almacen.auditoria.cedula_usuario', ['cedula' => $cedula, 'codigo' => $codigo]),
            PersonaAlmacen::Referido => __('almacen.auditoria.cedula_referido', ['cedula' => $cedula]),
            default => __('almacen.auditoria.cedula_no_encontrada', ['cedula' => $cedula]),
        });

        return $persona;
    }
}

<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ClaveRestablecida;
use App\Events\FichaModificada;
use App\Events\SesionesCerradas;
use App\Events\UsuarioCreado;
use App\Events\UsuarioEditado;
use App\Events\UsuariosImportados;
use App\Models\Auditoria;

/**
 * Auditoría de Usuarios (RF-USU-03…07). Por eventos de dominio y no con un observer:
 * cada ingreso actualiza `ultimo_acceso` y los comandos de consola auditan sus propias acciones.
 */
final class AuditarUsuarios
{
    public function handleUsuarioCreado(UsuarioCreado $event): void
    {
        $u = $event->usuario;

        Auditoria::registrar($event->por, 'usuario_creado', "{$u->codigo} ({$u->rol->etiqueta()}) {$u->nombre}");
    }

    public function handleUsuarioEditado(UsuarioEditado $event): void
    {
        Auditoria::registrar($event->por, 'usuario_editado', $event->detalle);
    }

    public function handleClaveRestablecida(ClaveRestablecida $event): void
    {
        Auditoria::registrar($event->por, 'clave_restablecida', $event->usuario->codigo);
    }

    public function handleSesionesCerradas(SesionesCerradas $event): void
    {
        Auditoria::registrar($event->por, 'sesiones_cerradas', $event->usuario->codigo);
    }

    public function handleFichaModificada(FichaModificada $event): void
    {
        Auditoria::registrar($event->por, $event->accion, $event->lider->codigo);
    }

    public function handleUsuariosImportados(UsuariosImportados $event): void
    {
        Auditoria::registrar($event->por, 'usuarios_importados', "{$event->cantidad} usuarios");
    }
}

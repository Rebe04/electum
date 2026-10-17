<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ClaveCambiada;
use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/**
 * Auditoría de acceso por eventos de autenticación (RF-AUT-01, RF-AUT-03, RF-AUT-05).
 *
 * Laravel registra cada método `handle*` por descubrimiento de eventos (app/Listeners),
 * por eso no se usa además Event::subscribe (registraría cada método dos veces).
 */
final class AuditarAcceso
{
    public function __construct(private readonly Request $request) {}

    /** Guarda el último acceso y la hora de ingreso (para el máximo de días de la sesión). */
    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof Usuario) {
            return;
        }

        $event->user->forceFill(['ultimo_acceso' => now()])->save();

        // Un ingreso fuera de una petición (consola) no tiene sesión.
        if ($this->request->hasSession()) {
            $this->request->session()->put('login_en', now()->getTimestamp());
        }

        Auditoria::registrar($event->user, 'inicio_sesion');
    }

    /**
     * Con la cuenta intentada, también si está inactiva (el proveedor no la entrega en el evento);
     * sin cuenta se guarda el texto escrito.
     */
    public function handleFailed(Failed $event): void
    {
        $usuario = $event->user instanceof Usuario ? $event->user : $this->cuentaIntentada();

        Auditoria::registrar($usuario, 'login_fallido', $usuario === null ? $this->usuarioEscrito() : null);
    }

    /** Solo se dispara en el fallo que bloquea la cuenta (LoginRequest::authenticate). */
    public function handleLockout(Lockout $event): void
    {
        $usuario = $this->cuentaIntentada();

        Auditoria::registrar($usuario, 'cuenta_bloqueada', $usuario === null ? $this->usuarioEscrito() : null);
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user instanceof Usuario) {
            Auditoria::registrar($event->user, 'cierre_sesion');
        }
    }

    public function handleClaveCambiada(ClaveCambiada $event): void
    {
        Auditoria::registrar($event->usuario, 'cambio_clave');
    }

    /** La cuenta del usuario escrito, activa o no (misma búsqueda que el ingreso). */
    private function cuentaIntentada(): ?Usuario
    {
        return Usuario::query()->porUsuario($this->request->string('usuario')->toString())->first();
    }

    /** El texto ya viene validado (`max:60` en LoginRequest): se audita completo. */
    private function usuarioEscrito(): string
    {
        return 'usuario: '.$this->request->string('usuario')->toString();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // R23: `name`, `auth` y `sidebarOpen` son del layout provisional del starter kit;
            // F3 los elimina junto con él. `auth.user` es mínimo (no se serializa el modelo).
            'name' => config('app.name'),
            'auth' => [
                'user' => self::usuarioLayout($request->user()),
                'can' => fn () => self::capacidades($request->user()),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // doc 03 §7 (F3 completa app, menu y flash).
            'app' => ['nombre' => config('app.name')],
            'yo' => fn () => self::yo($request->user()),
        ];
    }

    /**
     * Capacidades del usuario (Gates); vacío para el invitado.
     *
     * @return array<string, bool>
     */
    private static function capacidades(?Usuario $usuario): array
    {
        if ($usuario === null) {
            return [];
        }

        return collect(AppServiceProvider::CAPACIDADES)
            ->mapWithKeys(fn (string $gate): array => [$gate => Gate::forUser($usuario)->allows($gate)])
            ->all();
    }

    /**
     * @return array{id: int, name: string, email: string, avatar: null}|null
     */
    private static function usuarioLayout(?Usuario $usuario): ?array
    {
        if ($usuario === null) {
            return null;
        }

        return ['id' => $usuario->id, 'name' => $usuario->nombre, 'email' => $usuario->usuario, 'avatar' => null];
    }

    /**
     * RF-AUT-06 (routes/usuarios.js:62).
     *
     * @return array{id: int, codigo: string, nombre: string, usuario: string, rol: string, cambiar_clave: bool, coordinador: array{codigo: string, nombre: string}|null}|null
     */
    private static function yo(?Usuario $usuario): ?array
    {
        if ($usuario === null) {
            return null;
        }

        // Sin cachear la relación en el usuario compartido (auth.user la serializaría).
        $coordinador = $usuario->coordinador()->first(['codigo', 'nombre']);

        return [
            'id' => $usuario->id,
            'codigo' => $usuario->codigo,
            'nombre' => $usuario->nombre,
            'usuario' => $usuario->usuario,
            'rol' => $usuario->rol->value,
            'cambiar_clave' => $usuario->cambiar_clave,
            'coordinador' => $coordinador === null ? null : ['codigo' => $coordinador->codigo, 'nombre' => $coordinador->nombre],
        ];
    }
}

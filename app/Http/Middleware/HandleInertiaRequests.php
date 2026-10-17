<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use App\Support\MenuPrincipal;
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
            'app' => [
                'nombre' => config('app.name'),
                'registraduria_url' => config('campana.registraduria_url'),
                'autorizacion_datos' => (bool) config('campana.autorizacion_datos'),
            ],
            'auth' => [
                'user' => fn () => self::usuario($request->user()),
                'can' => fn () => self::capacidades($request->user()),
            ],
            'menu' => fn () => $request->user() === null ? [] : app(MenuPrincipal::class)->para($request->user()),
        ];
    }

    /**
     * Usuario actual (RF-AUT-06): identidad, rol, coordinador y clave temporal; nunca la
     * contraseña, la cédula ni el teléfono.
     *
     * @return array{id: int, codigo: string, nombre: string, usuario: string, rol: string, rol_etiqueta: string, cambiar_clave: bool, coordinador: array{codigo: string, nombre: string}|null}|null
     */
    private static function usuario(?Usuario $usuario): ?array
    {
        if ($usuario === null) {
            return null;
        }

        $coordinador = $usuario->coordinador;

        return [
            'id' => $usuario->id,
            'codigo' => $usuario->codigo,
            'nombre' => $usuario->nombre,
            'usuario' => $usuario->usuario,
            'rol' => $usuario->rol->value,
            'rol_etiqueta' => $usuario->rol->etiqueta(),
            'cambiar_clave' => $usuario->cambiar_clave,
            'soporte' => $usuario->soporte === true,
            'coordinador' => $coordinador === null ? null : ['codigo' => $coordinador->codigo, 'nombre' => $coordinador->nombre],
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
}

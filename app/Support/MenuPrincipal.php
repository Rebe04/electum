<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;

/**
 * Menú principal por rol (RF-SIS-07). Una entrada aparece cuando su pantalla ya existe
 * (ruta registrada) y el Gate del usuario la concede; el orden es el de la spec.
 */
final class MenuPrincipal
{
    /** @var list<array{id: string, ruta: string, gate: string|null}> */
    public const ENTRADAS = [
        ['id' => 'inicio', 'ruta' => 'tablero', 'gate' => 'ver-campana'],
        ['id' => 'registrar', 'ruta' => 'referidos.create', 'gate' => 'registrar'],
        ['id' => 'registros', 'ruta' => 'referidos.index', 'gate' => 'ver-campana'],
        ['id' => 'duplicados', 'ruta' => 'duplicados.index', 'gate' => 'supervisar'],
        ['id' => 'testigos', 'ruta' => 'testigos.index', 'gate' => 'supervisar'],
        ['id' => 'diae', 'ruta' => 'diae.index', 'gate' => 'ver-supervision'],
        ['id' => 'informes', 'ruta' => 'informes.index', 'gate' => 'ver-campana'],
        ['id' => 'mapa', 'ruta' => 'mapa.index', 'gate' => 'ver-supervision'],
        ['id' => 'almacen', 'ruta' => 'almacen.index', 'gate' => 'ver-almacen'],
        ['id' => 'misinsumos', 'ruta' => 'insumos.mios', 'gate' => 'recibir-insumos'],
        ['id' => 'agenda', 'ruta' => 'agenda.index', 'gate' => 'ver-agenda'],
        ['id' => 'consultas', 'ruta' => 'consultas.index', 'gate' => 'ver-consultas'],
        ['id' => 'usuarios', 'ruta' => 'usuarios.index', 'gate' => 'ver-usuarios'],
        ['id' => 'listas', 'ruta' => 'listas.index', 'gate' => 'administrar'],
        ['id' => 'auditoria', 'ruta' => 'auditoria.index', 'gate' => 'administrar'],
        ['id' => 'mesas', 'ruta' => 'mesas.index', 'gate' => 'reportar-e14'],
        ['id' => 'misbarrios', 'ruta' => 'barrios.mios', 'gate' => 'encuestar'],
        ['id' => 'ayuda', 'ruta' => 'ayuda', 'gate' => null],
        ['id' => 'cuenta', 'ruta' => 'cuenta', 'gate' => null],
    ];

    /** @return list<array{id: string, titulo: string, href: string}> */
    public function para(Usuario $usuario): array
    {
        $menu = [];

        foreach (self::ENTRADAS as $entrada) {
            if (! Route::has($entrada['ruta'])) {
                continue;
            }

            if ($entrada['gate'] !== null && Gate::forUser($usuario)->denies($entrada['gate'])) {
                continue;
            }

            $menu[] = [
                'id' => $entrada['id'],
                'titulo' => $this->titulo($entrada['id'], $usuario),
                'href' => route($entrada['ruta'], absolute: false),
            ];
        }

        return $menu;
    }

    /**
     * Pantalla de entrada tras ingresar (RF-SIS-07): la primera del menú; el líder entra a
     * Registrar aunque Inicio esté antes en su menú (MEJORA-07). Ayuda nunca es la entrada
     * (RF-SIS-11): un testigo sin mesas sigue entrando a Mi cuenta.
     */
    public function entrada(Usuario $usuario): string
    {
        $saltar = $usuario->rol === Rol::Lider ? ['inicio', 'ayuda'] : ['ayuda'];
        $menu = array_values(array_filter(
            $this->para($usuario),
            fn (array $entrada): bool => ! in_array($entrada['id'], $saltar, true),
        ));

        // Mi cuenta siempre está en el menú.
        return $menu[0]['href'];
    }

    private function titulo(string $id, Usuario $usuario): string
    {
        $propio = "menu.{$id}_{$usuario->rol->value}";

        return (string) (Lang::has($propio) ? __($propio) : __("menu.{$id}"));
    }
}

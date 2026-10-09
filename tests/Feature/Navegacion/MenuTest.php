<?php

declare(strict_types=1);

use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

dataset('menú por rol', [
    'admin' => ['admin', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['usuarios', 'Usuarios', '/usuarios'],
        ['listas', 'Listas', '/listas'],
        ['auditoria', 'Auditoría', '/auditoria'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'coordinador' => ['coordinador', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['usuarios', 'Mis líderes', '/usuarios'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'lider' => ['lider', [
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Mis registros', '/registros'],
        ['informes', 'Mi resumen', '/informes'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'testigo' => ['testigo', [
        ['mesas', 'Mis mesas', '/mesas'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
]);

describe('RF-SIS-07 Menú por rol', function () {
    it('muestra solo las pantallas del rol, en el orden y con los rótulos de la spec', function (string $rol, array $esperado) {
        registrarPantallasDelMenu();
        $usuario = Usuario::factory()->{$rol}()->create();

        $menu = array_map(fn (array $e) => ['id' => $e[0], 'titulo' => $e[1], 'href' => $e[2]], $esperado);

        ingresarComo($usuario)->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', $menu));
    })->with('menú por rol');

    it('omite las pantallas que aún no tienen ruta', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', [
                ['id' => 'cuenta', 'titulo' => 'Mi cuenta', 'href' => '/cuenta'],
            ]));
    });

    it('el invitado no recibe menú', function () {
        get(route('login'))->assertInertia(fn (Assert $p) => $p->where('menu', []));
    });

    it('una pantalla que no está en el menú del rol responde 403', function (string $rol, string $uri) {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->{$rol}()->create())->get($uri)->assertForbidden();
    })->with([
        'testigo en Registrar' => ['testigo', '/registrar'],
        'testigo en Usuarios' => ['testigo', '/usuarios'],
        'líder en Listas' => ['lider', '/listas'],
        'líder en Duplicados' => ['lider', '/duplicados'],
        'coordinador en Auditoría' => ['coordinador', '/auditoria'],
        'administrador en Mis mesas' => ['admin', '/mesas'],
    ]);

    it('el 403 de una pantalla ajena es la página de error, no una redirección', function () {
        registrarPantallasDelMenu();

        ingresarComo(Usuario::factory()->testigo()->create())->withHeaders(cabecerasInertia())->get('/registrar')
            ->assertForbidden()
            ->assertJsonPath('component', 'error');
    });
});

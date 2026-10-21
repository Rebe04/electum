<?php

declare(strict_types=1);

use App\Models\Usuario;
use App\Support\MenuPrincipal;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

dataset('menú por rol', [
    'admin' => ['admin', [
        ['inicio', 'Inicio', '/inicio'],
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['mapa', 'Mapa', '/mapa'],
        ['almacen', 'Almacén', '/almacen'],
        ['agenda', 'Agenda', '/agenda'],
        ['consultas', 'Consultas', '/consultas'],
        ['usuarios', 'Usuarios', '/usuarios'],
        ['listas', 'Listas', '/listas'],
        ['auditoria', 'Auditoría', '/auditoria'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'coordinador' => ['coordinador', [
        ['inicio', 'Inicio', '/inicio'],
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Registros', '/registros'],
        ['duplicados', 'Duplicados', '/duplicados'],
        ['testigos', 'Testigos', '/testigos'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['mapa', 'Mapa', '/mapa'],
        ['usuarios', 'Mis líderes', '/usuarios'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'lider' => ['lider', [
        ['inicio', 'Inicio', '/inicio'],
        ['registrar', 'Registrar', '/registrar'],
        ['registros', 'Mis registros', '/registros'],
        ['informes', 'Mi resumen', '/informes'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'testigo' => ['testigo', [
        ['mesas', 'Mis mesas', '/mesas'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'encuestador' => ['encuestador', [
        ['misbarrios', 'Mis barrios', '/mis-barrios'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'almacenista' => ['almacenista', [
        ['almacen', 'Almacén', '/almacen'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'coordinador de agenda' => ['coordinadorAgenda', [
        ['agenda', 'Agenda', '/agenda'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
    'candidato' => ['candidato', [
        ['inicio', 'Inicio', '/inicio'],
        ['registros', 'Registros', '/registros'],
        ['diae', 'Día E', '/dia-e'],
        ['informes', 'Informes', '/informes'],
        ['mapa', 'Mapa', '/mapa'],
        ['almacen', 'Almacén', '/almacen'],
        ['agenda', 'Agenda', '/agenda'],
        ['consultas', 'Consultas', '/consultas'],
        ['usuarios', 'Usuarios', '/usuarios'],
        ['ayuda', 'Ayuda', '/ayuda'],
        ['cuenta', 'Mi cuenta', '/cuenta'],
    ]],
]);

describe('RF-SIS-07 Menú por rol', function () {
    it('muestra solo las pantallas del rol, en el orden y con los rótulos de la spec', function (string $rol, array $esperado) {
        $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

        $menu = array_map(fn (array $e) => ['id' => $e[0], 'titulo' => $e[1], 'href' => $e[2]], $esperado);

        ingresarComo($usuario)->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('menu', $menu));
    })->with('menú por rol');

    it('el invitado no recibe menú', function () {
        get(route('login'))->assertInertia(fn (Assert $p) => $p->where('menu', []));
    });

    it('una pantalla que no está en el menú del rol responde 403', function (string $rol, string $uri) {

        ingresarComo(Usuario::factory()->{$rol}()->create())->get($uri)->assertForbidden();
    })->with([
        'testigo en Registrar' => ['testigo', '/registrar'],
        'testigo en Inicio' => ['testigo', '/inicio'],
        'encuestador en Inicio' => ['encuestador', '/inicio'],
        'testigo en Usuarios' => ['testigo', '/usuarios'],
        'líder en Listas' => ['lider', '/listas'],
        'líder en Duplicados' => ['lider', '/duplicados'],
        'coordinador en Auditoría' => ['coordinador', '/auditoria'],
        'administrador en Mis mesas' => ['admin', '/mesas'],
        'encuestador en Registrar' => ['encuestador', '/registrar'],
        'encuestador en Usuarios' => ['encuestador', '/usuarios'],
        'encuestador en Listas' => ['encuestador', '/listas'],
        'encuestador en Mis mesas' => ['encuestador', '/mesas'],
        'coordinador en Consultas' => ['coordinador', '/consultas'],
        'líder en Consultas' => ['lider', '/consultas'],
        'encuestador en Consultas' => ['encuestador', '/consultas'],
        'almacenista en Inicio' => ['almacenista', '/inicio'],
        'almacenista en Registrar' => ['almacenista', '/registrar'],
        'almacenista en Usuarios' => ['almacenista', '/usuarios'],
        'almacenista en Mapa' => ['almacenista', '/mapa'],
        'almacenista en Insumos' => ['almacenista', '/almacen/insumos'],
        'coordinador en Almacén' => ['coordinador', '/almacen'],
        'líder en Almacén' => ['lider', '/almacen'],
        'encuestador en Almacén' => ['encuestador', '/almacen'],
    ]);

    it('el 403 de una pantalla ajena es la página de error, no una redirección', function () {

        ingresarComo(Usuario::factory()->testigo()->create())->withHeaders(cabecerasInertia())->get('/registrar')
            ->assertForbidden()
            ->assertJsonPath('component', 'error');
    });
});

/**
 * Entradas del menú cuya ruta registrada no exige el mismo Gate: el menú mostraría un enlace que
 * responde 403 (o lo ocultaría a quien sí puede entrar).
 *
 * @return list<string>
 */
function entradasConGateDistintoAlDeSuRuta(): array
{
    $distintas = [];

    foreach (MenuPrincipal::ENTRADAS as $entrada) {
        $ruta = Route::getRoutes()->getByName($entrada['ruta']);

        if ($ruta === null) {
            continue;
        }

        $gates = [];

        foreach ($ruta->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $gates[] = substr($middleware, 4);
            }
        }

        $esperados = $entrada['gate'] === null ? [] : [$entrada['gate']];

        if ($gates !== $esperados) {
            $distintas[] = $entrada['ruta'];
        }
    }

    return $distintas;
}

describe('RF-SIS-07 Menú y rutas usan el mismo Gate', function () {
    it('cada entrada con ruta registrada exige el mismo Gate que su ruta', function () {
        expect(entradasConGateDistintoAlDeSuRuta())->toBe([]);
    });

    it('lo comprueba con las pantallas de doc 05 registradas', function () {

        expect(entradasConGateDistintoAlDeSuRuta())->toBe([]);
    });

    it('detecta una ruta con un Gate distinto al del menú', function () {
        Route::middleware(['web', 'auth', 'limite.sesion', 'clave.cambiada', 'can:administrar'])
            ->get('/registros', fn () => 'ok')->name('referidos.index');
        Route::getRoutes()->refreshNameLookups();

        expect(entradasConGateDistintoAlDeSuRuta())->toBe(['referidos.index']);
    });
});

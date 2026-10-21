<?php

declare(strict_types=1);

use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

describe('RF-AUT-06 Usuario actual', function () {
    it('auth.user del líder trae exactamente su cuenta y su coordinador', function () {
        $coord = Usuario::factory()->coordinador()->create(['nombre' => 'Coordinadora Uno']);
        $lider = Usuario::factory()->lider($coord)->create(['nombre' => 'Líder Uno']);

        ingresarComo($lider)->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('auth.user', [
            'id' => $lider->id,
            'codigo' => $lider->codigo,
            'nombre' => 'Líder Uno',
            'usuario' => $lider->usuario,
            'rol' => 'lider',
            'rol_etiqueta' => 'Líder',
            'cambiar_clave' => false,
            'soporte' => false,
            'coordinador' => ['codigo' => $coord->codigo, 'nombre' => 'Coordinadora Uno'],
        ]));
    });

    it('auth.user dice al soporte que lo es, para lo que solo él puede hacer (RN-20)', function () {
        ingresarComo(Usuario::factory()->soporte()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.user.soporte', true));
    });

    it('auth.user del administrador no tiene coordinador', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('auth.user.rol', 'admin')->where('auth.user.coordinador', null));
    });

    it('auth.user no expone contraseña, cédula ni teléfono', function () {
        ingresarComo(Usuario::factory()->create())->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p
            ->missing('auth.user.password')
            ->missing('auth.user.cedula')
            ->missing('auth.user.telefono')
            ->missing('auth.user.remember_token'));
    });

    it('auth.user es null para el invitado', function () {
        get('/login')->assertInertia(fn (Assert $p) => $p->where('auth.user', null));
    });

    it('no comparte yo ni los nombres del starter kit', function () {
        ingresarComo(Usuario::factory()->create())->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p
            ->missing('yo')
            ->missing('name')
            ->missing('quote')
            ->missing('sidebarOpen'));
    });
});

describe('RF-SIS-02 Nombre de la campaña', function () {
    it('app.nombre es config(app.name)', function () {
        config(['app.name' => 'Campaña Prueba']);

        get('/login')->assertInertia(fn (Assert $p) => $p->where('app.nombre', 'Campaña Prueba'));
    });

    it('el título HTML usa el mismo nombre', function () {
        config(['app.name' => 'Campaña Prueba']);

        expect((string) get('/login')->getContent())->toContain('<title>Campaña Prueba</title>');
    });
});

describe('RF-REF-10 y RN-12 Configuración de Registrar', function () {
    it('el enlace oficial está configurado y llega a la página', function () {
        config(['campana.registraduria_url' => 'https://consulta.example/censo/']);

        ingresarComo(Usuario::factory()->lider()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('app.registraduria_url', 'https://consulta.example/censo/'));
    });

    it('comparte si la autorización de datos es obligatoria', function (bool $exigida) {
        config(['campana.autorizacion_datos' => $exigida]);

        ingresarComo(Usuario::factory()->lider()->create())->get(route('cuenta'))
            ->assertInertia(fn (Assert $p) => $p->where('app.autorizacion_datos', $exigida));
    })->with(['exigida' => [true], 'desactivada' => [false]]);
});

describe('RN-05 Capacidades', function () {
    it('comparte auth.can con las capacidades del líder', function () {
        ingresarComo(Usuario::factory()->lider()->create())->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p
            ->where('auth.can', ['registrar' => true, 'supervisar' => false, 'administrar' => false, 'reportar-e14' => false, 'encuestar' => false, 'operar-almacen' => false, 'ver-todo' => false, 'solo-lectura' => false]));
    });

    it('auth.can es vacío para el invitado', function () {
        get('/login')->assertInertia(fn (Assert $p) => $p->where('auth.can', []));
    });
});

describe('Avisos (flash toast)', function () {
    it('el aviso del cambio de clave llega en flash.toast de la siguiente página', function () {
        sanMartin(); // la siguiente página del líder es Registrar (RN-13)
        $u = Usuario::factory()->conClaveTemporal()->create();

        $pagina = ingresarComo($u)->withHeaders(cabecerasInertia())->followingRedirects()
            ->put(route('clave.update'), [
                'current_password' => UsuarioFactory::CLAVE,
                'password' => 'Nueva2026x',
                'password_confirmation' => 'Nueva2026x',
            ]);

        $pagina->assertOk()
            ->assertJsonPath('flash.toast', ['tipo' => 'exito', 'mensaje' => 'Contraseña actualizada.'])
            ->assertJsonMissingPath('props.flash')
            ->assertJsonMissingPath('props.toast');
    });
});

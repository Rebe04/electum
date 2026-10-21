<?php

declare(strict_types=1);

use App\Enums\Rol;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\get;

/** @return list<string> */
function titulosDeAyuda(Usuario $usuario): array
{
    $secciones = ingresarComo($usuario)->get(route('ayuda'))->inertiaProps('secciones');

    return array_column($secciones, 'titulo');
}

describe('RF-SIS-11 Ayuda por rol', function () {
    it('cada rol ve su guía y, al final, lo común a todos', function (string $rol, string $primera) {
        $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

        $titulos = titulosDeAyuda($usuario);

        expect($titulos[0])->toBe($primera)
            ->and(array_slice($titulos, -2))->toBe(['Mi cuenta y su contraseña', 'Datos personales']);
    })->with([
        'admin' => ['admin', 'Inicio: la campaña de un vistazo'],
        'coordinador' => ['coordinador', 'Inicio: su equipo de un vistazo'],
        'líder' => ['lider', 'Registrar personas'],
        'testigo' => ['testigo', 'Su trabajo el día de la elección'],
        'encuestador' => ['encuestador', 'Su trabajo'],
        'almacenista' => ['almacenista', 'Su trabajo'],
        'coordinador de agenda' => ['coordinadorAgenda', 'Su trabajo'],
        'candidato' => ['candidato', 'Su cuenta'],
    ]);

    it('nombra el rol de quien la abre y entrega texto y pasos de cada sección', function () {
        ingresarComo(testigoQueReporta())->get(route('ayuda'))
            ->assertInertia(fn (Assert $p) => $p->component('Ayuda/Index')
                ->where('intro', fn (string $intro) => str_contains($intro, 'su usuario de Testigo'))
                ->where('secciones.1.titulo', 'Enviar el E-14 de una mesa')
                ->where('secciones.1.texto', null)
                ->where('secciones.1.pasos.0', 'Espere a que el jurado termine el conteo y firme el formulario E-14.')
                ->where('secciones.0.pasos', []));
    });

    it('un testigo no ve la guía de otro rol', function () {
        $titulos = titulosDeAyuda(testigoQueReporta());

        expect(array_intersect($titulos, ['Registrar personas', 'Consultas de intención de voto']))->toBe([]);
    });

    it('el soporte ve la guía del administrador', function () {
        expect(titulosDeAyuda(Usuario::factory()->soporte()->create())[0])->toBe('Inicio: la campaña de un vistazo');
    });

    it('todo rol tiene su guía: un rol nuevo no puede quedar sin ayuda', function (Rol $rol) {
        $guia = __("ayuda.{$rol->value}");

        expect(is_array($guia) && $guia !== [])->toBeTrue();
    })->with(Rol::cases());

    it('sin sesión lleva al ingreso', function () {
        get(route('ayuda'))->assertRedirect(route('login'));
    });
});

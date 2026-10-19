<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Referido;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Props iniciales y diferidas de Inicio, por separado.
 *
 * @return array{iniciales: array<string, mixed>, diferidas: array<string, mixed>}
 */
function inicioConMapa(Usuario $como): array
{
    $iniciales = [];
    $diferidas = [];

    ingresarComo($como)->get(route('tablero'))->assertOk()->assertInertia(function (Assert $p) use (&$iniciales, &$diferidas) {
        $iniciales = $p->toArray()['props'];
        $p->loadDeferredProps(function (Assert $d) use (&$diferidas) {
            $diferidas = $d->toArray()['props'];
        });
    });

    return ['iniciales' => $iniciales, 'diferidas' => $diferidas];
}

/** @param  array<string, int>  $porBarrio  nombre de la lista ⇒ registros activos */
function registrosEn(Usuario $lider, array $porBarrio): void
{
    foreach ($porBarrio as $nombre => $cantidad) {
        $barrio = Barrio::query()->firstOrCreate(['nombre' => $nombre, 'municipio_id' => sanMartin()->id]);
        Referido::factory()->count($cantidad)->de($lider)->create(['barrio_id' => $barrio->id, 'municipio_id' => sanMartin()->id]);
    }
}

beforeEach(fn () => sanMartin());

describe('RF-INF-06 · Mapa del municipio en Inicio', function () {
    it('el administrador recibe diferido el mapa con las pestañas Casco urbano y Veredas', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        registrosEn(Usuario::factory()->lider($coordinador)->create(), ['El Prado' => 2, 'Vereda La Castañeda' => 1]);
        registrosEn(Usuario::factory()->lider()->create(), ['Barrio El Prado' => 1, 'Inventado' => 4]);

        ['iniciales' => $iniciales, 'diferidas' => $diferidas] = inicioConMapa(Usuario::factory()->admin()->create());
        $mapa = $diferidas['mapa'];

        expect($iniciales)->not->toHaveKey('mapa')
            ->and(array_column($mapa['niveles'], 'clave'))->toBe(['barrios', 'veredas'])
            ->and(array_column($mapa['niveles'], 'titulo'))->toBe(['Casco urbano', 'Veredas'])
            ->and($mapa['niveles'][0]['archivo'])->toStartWith('/geo/meta/san-martin.json?v=')
            ->and($mapa['municipio'])->toBe('San Martín')
            ->and($mapa['datos'])->toBe([
                'barrios' => [['nombre' => 'El Prado', 'referidos' => 3, 'lideres' => 2]],
                'veredas' => [['nombre' => 'La Castañeda', 'referidos' => 1, 'lideres' => 1]],
                'casco' => 3,
            ]);
    });

    it('el coordinador recibe solo su equipo', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        registrosEn(Usuario::factory()->lider($coordinador)->create(), ['El Prado' => 2]);
        registrosEn(Usuario::factory()->lider()->create(), ['El Prado' => 5]);

        $mapa = inicioConMapa($coordinador)['diferidas']['mapa'];

        expect($mapa['datos']['barrios'])->toBe([['nombre' => 'El Prado', 'referidos' => 2, 'lideres' => 1]]);
    });

    it('el líder no recibe el mapa: conserva la lista de barrios', function () {
        $lider = Usuario::factory()->lider()->create();
        registrosEn($lider, ['El Prado' => 2]);

        ['iniciales' => $iniciales, 'diferidas' => $diferidas] = inicioConMapa($lider);

        expect($iniciales)->not->toHaveKey('mapa')
            ->and($diferidas)->not->toHaveKey('mapa')
            ->and($diferidas['barrios']['filas'])->toBe([['barrio' => 'El Prado', 'municipio' => 'San Martín (Meta)', 'personas' => 2]]);
    });

    it('sin mapa de barrios ni de veredas del municipio llega vacío', function () {
        config(['campana.municipio_predeterminado' => 'Meta/Granada']);
        granada();

        expect(inicioConMapa(Usuario::factory()->admin()->create())['diferidas']['mapa'])->toBeNull();
    });
});

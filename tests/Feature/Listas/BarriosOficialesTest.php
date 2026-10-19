<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => sanMartin());

describe('RF-LIS-07 · Barrios y veredas oficiales del municipio', function () {
    it('Listas ofrece cargar los oficiales de cada municipio con mapa, con cuántos barrios y veredas trae', function () {
        ingresarComo(Usuario::factory()->admin()->create())->get(route('listas.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Listas/Index')
                ->where('oficiales', [
                    ['municipio' => 'Meta/San Martín', 'nombre' => 'San Martín', 'barrios' => 45, 'veredas' => 28],
                ]));
    });

    it('carga los 73 de San Martín: barrios sin prefijo y veredas como "Vereda {nombre}", activos y auditados', function () {
        $admin = Usuario::factory()->admin()->create();

        ingresarComo($admin)->post(route('barrios.oficiales'), ['municipio' => 'Meta/San Martín'])
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '73 agregado(s) de 73']);

        $nombres = Barrio::query()->where('municipio_id', sanMartin()->id)->pluck('nombre')->all();

        expect($nombres)->toHaveCount(73)
            ->toContain('IV Centenario', 'Once de Noviembre', 'Los Molinos', 'Vereda La Castañeda', 'Vereda Gualas-Bajo Humadea')
            ->and(array_intersect($nombres, ['Cuarto Centenario', 'La Castañeda']))->toBe([])
            ->and(Barrio::query()->where('activo', false)->count())->toBe(0)
            ->and(detallesDeAuditoria('lista_agregada'))->toBe(['barrios y veredas oficiales de Meta/San Martín: 73 nuevos']);
    });

    it('los que ya existen en el municipio (sin distinguir mayúsculas) no se repiten ni cambian de estado', function () {
        $existente = Barrio::factory()->create(['nombre' => 'vereda la castañeda', 'activo' => false]);
        // El mismo nombre en otro municipio no cuenta.
        Barrio::factory()->de(granada())->create(['nombre' => 'El Prado']);
        $sesion = ingresarComo(Usuario::factory()->admin()->create());

        $sesion->post(route('barrios.oficiales'), ['municipio' => 'Meta/San Martín'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '72 agregado(s) de 73']);

        expect(Barrio::query()->where('municipio_id', sanMartin()->id)->count())->toBe(73)
            ->and($existente->fresh()?->only(['nombre', 'activo']))->toBe(['nombre' => 'vereda la castañeda', 'activo' => false]);

        $sesion->post(route('barrios.oficiales'), ['municipio' => 'Meta/San Martín'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '0 agregado(s) de 73']);

        expect(detallesDeAuditoria('lista_agregada'))->toBe([
            'barrios y veredas oficiales de Meta/San Martín: 72 nuevos',
            'barrios y veredas oficiales de Meta/San Martín: 0 nuevos',
        ]);
    });

    it('un municipio sin mapa es un error de validación', function (mixed $municipio) {
        granada();

        ingresarComo(Usuario::factory()->admin()->create())
            ->from(route('listas.index'))
            ->post(route('barrios.oficiales'), ['municipio' => $municipio])
            ->assertRedirect(route('listas.index'))
            ->assertSessionHasErrorsIn('oficiales', ['municipio' => 'No hay mapa oficial para ese municipio.']);

        expect(Barrio::query()->count())->toBe(0);
    })->with(['Meta/Granada', 'Meta/Villa Inventada', 'San Martín', '../meta']);

    it('sin municipio es un error de validación', function () {
        ingresarComo(Usuario::factory()->admin()->create())
            ->post(route('barrios.oficiales'), [])
            ->assertSessionHasErrorsIn('oficiales', 'municipio');
    });

    it('el coordinador no puede (403)', function () {
        ingresarComo(Usuario::factory()->coordinador()->create())
            ->post(route('barrios.oficiales'), ['municipio' => 'Meta/San Martín'])
            ->assertForbidden();

        expect(Barrio::query()->count())->toBe(0);
    });

    it('el soporte puede cargarlos', function () {
        ingresarComo(Usuario::factory()->soporte()->create())
            ->post(route('barrios.oficiales'), ['municipio' => 'Meta/San Martín'])
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => '73 agregado(s) de 73']);
    });
});

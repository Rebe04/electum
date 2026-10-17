<?php

declare(strict_types=1);

use App\Http\Requests\Auth\LoginRequest;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

describe('RF-TES-06 Dar y restablecer acceso', function () {
    it('sin usuario crea uno con el siguiente T-###, la clave temporal y lo enlaza', function () {
        $e = escenarioTestigos();
        Usuario::factory()->testigo()->create(['codigo' => 'T-004']);
        $testigo = testigoDe($e, $e['c1'], ['nombre_completo' => 'Pedro Pablo', 'telefono' => '3001112233']);

        $respuesta = ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.acceso', $testigo))->assertSessionHasNoErrors();

        $usuario = $testigo->refresh()->usuario()->firstOrFail();
        $credenciales = flashInertia($respuesta, 'credenciales');
        expect($usuario->only(['codigo', 'usuario', 'nombre', 'telefono', 'activo', 'cambiar_clave']))->toBe([
            'codigo' => 'T-005', 'usuario' => 'T-005', 'nombre' => 'Pedro Pablo', 'telefono' => '3001112233', 'activo' => true, 'cambiar_clave' => true,
        ])->and($usuario->rol->value)->toBe('testigo')
            ->and($credenciales['usuario'] ?? null)->toBe('T-005')
            ->and(Hash::check((string) ($credenciales['clave'] ?? ''), $usuario->password))->toBeTrue()
            ->and(detallesDeAuditoria('acceso_testigo_creado'))->toBe(["T-005 para testigo #{$testigo->id}"]);
    });

    it('con usuario: nueva clave, activo, desbloqueado, datos sincronizados y sesiones cerradas', function () {
        $e = escenarioTestigos();
        $usuario = Usuario::factory()->testigo()->create(['codigo' => 'T-001', 'nombre' => 'Viejo', 'cambiar_clave' => false]);
        $testigo = testigoDe($e, $e['c1'], ['usuario_id' => $usuario->id, 'nombre_completo' => 'Nuevo Nombre', 'telefono' => '3009998877']);
        $sesion = sesionEnBase($usuario, 1);
        RateLimiter::hit(LoginRequest::claveBloqueo('T-001'), 600);
        expect(LoginRequest::bloqueada('T-001'))->toBeTrue();

        $respuesta = ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.acceso', $testigo));

        $usuario->refresh();
        expect($usuario->nombre)->toBe('Nuevo Nombre')->and($usuario->telefono)->toBe('3009998877')
            ->and($usuario->cambiar_clave)->toBeTrue()
            ->and(Hash::check((string) (flashInertia($respuesta, 'credenciales')['clave'] ?? ''), $usuario->password))->toBeTrue()
            ->and(LoginRequest::bloqueada('T-001'))->toBeFalse()
            ->and(DB::table('sessions')->where('id', $sesion)->exists())->toBeFalse()
            ->and(detallesDeAuditoria('clave_restablecida'))->toBe(['testigo T-001']);
    });

    it('un testigo retirado no recibe acceso', function () {
        $e = escenarioTestigos();
        $testigo = testigoDe($e, $e['c1'], ['activo' => false]);

        ingresarComo($e['c1'])->from(route('testigos.index'))->post(route('testigos.acceso', $testigo))
            ->assertSessionHasErrors(['testigo' => 'El testigo está retirado: reactívelo antes de darle acceso.']);

        expect($testigo->refresh()->usuario_id)->toBeNull();
    });

    it('otro coordinador no da acceso a ese testigo (404)', function () {
        $e = escenarioTestigos();

        ingresarComo($e['c2'])->post(route('testigos.acceso', testigoDe($e, $e['c1'])))->assertNotFound();
    });
});

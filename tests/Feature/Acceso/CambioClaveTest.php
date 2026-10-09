<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Database\Factories\UsuarioFactory;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Cliente;

use function Pest\Laravel\actingAs;

it('rechaza con el mensaje del legado', function (array $datos, string $mensaje) {
    $u = Usuario::factory()->conClaveTemporal()->create();
    $hash = $u->password;

    actingAs($u)->putJson('/cuenta/clave', $datos)
        ->assertStatus(400)->assertExactJson(['error' => $mensaje]);

    $u->refresh();
    expect($u->password)->toBe($hash)
        ->and(Hash::check(UsuarioFactory::CLAVE, $u->password))->toBeTrue()
        ->and($u->cambiar_clave)->toBeTrue()
        ->and(Auditoria::query()->where('accion', 'cambio_clave')->exists())->toBeFalse();
})->with([
    'actual incorrecta' => [['actual' => 'otra', 'nueva' => 'Nueva2026x'], 'La contraseña actual no es correcta.'],
    'la actual se revisa primero' => [['actual' => 'otra', 'nueva' => 'x'], 'La contraseña actual no es correcta.'],
    'corta' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Ab1'], 'La contraseña debe tener al menos 8 caracteres.'],
    'larga' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => str_repeat('a1', 101)], 'La contraseña es demasiado larga.'],
    'sin números' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => 'solamenteletras'], 'La contraseña debe combinar letras y números.'],
    'sin letras' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => '1234567890'], 'La contraseña debe combinar letras y números.'],
    'igual a la actual' => [['actual' => UsuarioFactory::CLAVE, 'nueva' => UsuarioFactory::CLAVE], 'La nueva contraseña debe ser diferente a la actual.'],
]);

it('guarda la nueva clave, quita la obligación y audita', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();

    actingAs($u)->put('/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Ñandú2026x'])
        ->assertRedirect('/')->assertSessionHas('exito', 'Contraseña actualizada');

    $u->refresh();
    expect(Hash::check('Ñandú2026x', $u->password))->toBeTrue()
        ->and($u->cambiar_clave)->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'cambio_clave')->value('usuario_id'))->toBe($u->id);

    (new Cliente)->ingresar($u->usuario, 'Ñandú2026x');
});

it('desde Mi cuenta vuelve a la misma página', function () {
    actingAs(Usuario::factory()->create())->from('/cuenta')
        ->put('/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Nueva2026x'])
        ->assertRedirect('/cuenta');
});

it('cierra las demás sesiones y conserva la actual', function () {
    $u = Usuario::factory()->create();
    $celular = (new Cliente)->ingresar($u->usuario, UsuarioFactory::CLAVE);
    $computador = (new Cliente)->ingresar($u->usuario, UsuarioFactory::CLAVE);

    $celular->inertia('PUT', '/cuenta/clave', ['actual' => UsuarioFactory::CLAVE, 'nueva' => 'Nueva2026x'])->assertRedirect();

    $celular->json('GET', '/')->assertOk();
    $computador->json('GET', '/')->assertUnauthorized()->assertJson(['codigo' => 'sesion']);
});

it('muestra la pantalla solo si el cambio está pendiente', function () {
    actingAs(Usuario::factory()->conClaveTemporal()->create())->get('/cambiar-clave')
        ->assertInertia(fn (Assert $p) => $p->component('auth/cambiar-clave'));

    actingAs(Usuario::factory()->create())->get('/cambiar-clave')->assertRedirect('/');
});

it('permite salir con el cambio pendiente', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();
    $c = new Cliente;
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE]);

    $c->inertia('POST', '/logout')->assertRedirect('/login');
});

it('con error en Inertia vuelve a la pantalla y muestra el mensaje', function () {
    $u = Usuario::factory()->conClaveTemporal()->create();
    $c = (new Cliente);
    $c->inertia('POST', '/login', ['usuario' => $u->usuario, 'clave' => UsuarioFactory::CLAVE])->assertRedirect('/cambiar-clave');
    $c->inertia('GET', '/cambiar-clave')->assertOk();

    $c->inertia('PUT', '/cuenta/clave', ['actual' => 'mala', 'nueva' => 'Nueva2026x'])->assertRedirect('/cambiar-clave');

    expect($c->inertia('GET', '/cambiar-clave')->json('props.errors.error'))->toBe('La contraseña actual no es correcta.');
});

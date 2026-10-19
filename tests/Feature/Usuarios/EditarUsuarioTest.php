<?php

declare(strict_types=1);

use App\Actions\Usuarios\ActualizarUsuario;
use App\Enums\Rol;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Datos actuales del usuario como los envía el formulario, con $cambios encima.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function formularioDe(Usuario $usuario, array $cambios = []): array
{
    return [
        'rol' => $usuario->rol->value,
        'nombre' => $usuario->nombre,
        'codigo' => $usuario->codigo,
        'telefono' => $usuario->telefono,
        'coordinador_id' => $usuario->coordinador_id,
        'activo' => $usuario->activo,
        ...$cambios,
    ];
}

/**
 * @param  array<string, mixed>  $cambios
 * @return TestResponse<Response>
 */
function editarUsuario(Usuario $quien, Usuario $usuario, array $cambios = []): TestResponse
{
    return ingresarComo($quien)->from(route('usuarios.index'))
        ->put(route('usuarios.update', $usuario), formularioDe($usuario, $cambios));
}

/** El administrador A-001 de cada prueba. */
function adminPrincipal(): Usuario
{
    return Usuario::query()->where('codigo', 'A-001')->first() ?? Usuario::factory()->admin()->create(['codigo' => 'A-001']);
}

describe('RF-USU-05 Editar usuario', function () {
    it('guarda los cambios, avisa y audita el detalle de la spec', function () {
        $c1 = Usuario::factory()->coordinador()->create(['codigo' => 'C-001']);
        $lider = Usuario::factory()->lider($c1)->create(['codigo' => 'L-004', 'telefono' => null]);

        editarUsuario(adminPrincipal(), $lider, ['rol' => 'coordinador', 'coordinador_id' => $c1->id, 'telefono' => '3001234567'])
            ->assertRedirect(route('usuarios.index'))
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['tipo' => 'exito', 'mensaje' => 'Usuario actualizado']);

        $lider->refresh();
        expect($lider->rol)->toBe(Rol::Coordinador)
            ->and($lider->coordinador_id)->toBeNull()
            ->and(detallesDeAuditoria('usuario_editado'))
            ->toBe(['L-004: rol: Líder → Coordinador; coordinador: C-001 → —; teléfono: — → 3001234567']);
    });

    it('escribe todos los cambios en el orden de la spec', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'nombre' => 'Ana Pérez', 'telefono' => '3001112233']);

        editarUsuario(adminPrincipal(), $lider, ['codigo' => 'l-100', 'activo' => false, 'nombre' => 'Ana María Pérez', 'telefono' => ''])
            ->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('usuario_editado'))->toBe([
            'L-001: código: L-001 → L-100; estado: activo → inactivo; nombre: Ana Pérez → Ana María Pérez; teléfono: 3001112233 → —',
        ]);
    });

    it('sin cambios lo dice en la auditoría', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);

        editarUsuario(adminPrincipal(), $lider)->assertSessionHasNoErrors();

        expect(detallesDeAuditoria('usuario_editado'))->toBe(['L-001: sin cambios']);
    });

    it('cambia el código pero no el usuario de ingreso', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'usuario' => 'L-001']);

        editarUsuario(adminPrincipal(), $lider, ['codigo' => 'ZONA-1'])->assertSessionHasNoErrors();

        expect($lider->refresh()->codigo)->toBe('ZONA-1')->and($lider->usuario)->toBe('L-001');
    });

    it('el código es obligatorio y único sin contar el propio', function () {
        Usuario::factory()->lider()->create(['codigo' => 'L-002', 'usuario' => 'L-002']);
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001', 'usuario' => 'ana']);

        editarUsuario(adminPrincipal(), $lider, ['codigo' => ''])->assertSessionHasErrors('codigo');
        editarUsuario(adminPrincipal(), $lider, ['codigo' => 'l-002'])->assertSessionHasErrors(['codigo' => 'El código L-002 ya existe.']);
        editarUsuario(adminPrincipal(), $lider, ['codigo' => 'ANA'])->assertSessionHasNoErrors();
        editarUsuario(adminPrincipal(), $lider->refresh(), ['codigo' => 'l-001'])->assertSessionHasNoErrors();
    });

    it('un coordinador degradado libera a sus líderes', function (string $nuevoRol) {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lideres = Usuario::factory()->lider($coordinador)->count(2)->create();

        editarUsuario(adminPrincipal(), $coordinador, ['rol' => $nuevoRol])->assertSessionHasNoErrors();

        expect(Usuario::query()->whereKey($lideres->modelKeys())->whereNull('coordinador_id')->count())->toBe(2);
    })->with(['lider', 'encuestador']);

    it('nadie es su propio coordinador', function () {
        $coordinador = Usuario::factory()->coordinador()->create();

        editarUsuario(adminPrincipal(), $coordinador, ['rol' => 'lider', 'coordinador_id' => $coordinador->id])
            ->assertSessionHasErrors(['coordinador_id' => 'Un usuario no puede ser su propio coordinador.']);
    });

    it('no pasa a encuestador a quien tiene registros a su nombre', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->descartado()->create();

        editarUsuario(adminPrincipal(), $lider, ['rol' => 'encuestador'])
            ->assertSessionHasErrors(['rol' => 'Este usuario tiene registros a su nombre; no puede ser encuestador.']);
    });

    it('un encuestador con respuestas de consultas no deja de ser encuestador, ni con el soporte', function (string $rol) {
        $encuestador = Usuario::factory()->encuestador()->create();
        ConsultaRespuesta::factory()->anulada()->create(['encuestador_id' => $encuestador->id]);

        editarUsuario(adminPrincipal(), $encuestador, ['rol' => $rol])
            ->assertSessionHasErrors(['rol' => 'Este encuestador tiene respuestas de consultas; no puede cambiar de rol.']);
        editarUsuario(Usuario::factory()->soporte()->create(), $encuestador, ['rol' => $rol])
            ->assertSessionHasErrors('rol');

        expect($encuestador->refresh()->rol)->toBe(Rol::Encuestador);
    })->with(['lider', 'coordinador', 'admin']);

    it('un encuestador con respuestas sí cambia sus otros datos, y sin respuestas cambia de rol', function () {
        $conRespuestas = Usuario::factory()->encuestador()->create();
        ConsultaRespuesta::factory()->create(['encuestador_id' => $conRespuestas->id]);
        $sinRespuestas = Usuario::factory()->encuestador()->create();

        editarUsuario(adminPrincipal(), $conRespuestas, ['nombre' => 'Encuestadora Nueva', 'activo' => false])->assertSessionHasNoErrors();
        editarUsuario(adminPrincipal(), $sinRespuestas, ['rol' => 'lider'])->assertSessionHasNoErrors();

        expect($conRespuestas->refresh()->nombre)->toBe('Encuestadora Nueva')
            ->and($sinRespuestas->refresh()->rol)->toBe(Rol::Lider);
    });

    it('un encuestador sin respuestas que cambia de rol deja sus barrios asignados; desactivarlo no', function () {
        $cambia = Usuario::factory()->encuestador()->create();
        $desactivado = Usuario::factory()->encuestador()->create();
        ConsultaAsignacion::factory()->count(2)->create(['encuestador_id' => $cambia->id]);
        ConsultaAsignacion::factory()->create(['encuestador_id' => $desactivado->id]);

        editarUsuario(adminPrincipal(), $cambia, ['rol' => 'lider'])->assertSessionHasNoErrors();
        editarUsuario(adminPrincipal(), $desactivado, ['activo' => false])->assertSessionHasNoErrors();

        expect($cambia->asignacionesConsulta()->count())->toBe(0)
            ->and($desactivado->asignacionesConsulta()->count())->toBe(1);
    });

    it('desactivar cierra sus sesiones al instante y conserva sus registros', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create();
        sesionEnBase($lider, 5);

        editarUsuario(adminPrincipal(), $lider, ['activo' => false])->assertSessionHasNoErrors();

        expect(DB::table('sessions')->where('user_id', $lider->id)->count())->toBe(0)
            ->and($lider->referidos()->activos()->count())->toBe(1);
        sesionGuardadaDe($lider->refresh())->get(route('cuenta'))->assertRedirect(route('login'));
    });

    it('un administrador no se quita el rol ni se desactiva', function () {
        editarUsuario(adminPrincipal(), adminPrincipal(), ['rol' => 'coordinador'])
            ->assertSessionHasErrors(['rol' => 'No puede quitarse el rol de administrador.']);
        editarUsuario(adminPrincipal(), adminPrincipal(), ['activo' => false])
            ->assertSessionHasErrors(['activo' => 'No puede desactivar su propio usuario.']);
        editarUsuario(adminPrincipal(), adminPrincipal(), ['nombre' => 'Admin Principal'])->assertSessionHasNoErrors();
    });

    it('siempre queda al menos un administrador activo', function () {
        expect(fn () => app(ActualizarUsuario::class)->handle(adminPrincipal(), adminPrincipal(), ['activo' => false]))
            ->toThrow(ValidationException::class, 'Debe quedar al menos un administrador activo.');
    });

    it('asigna, cambia y quita el coordinador de un líder', function () {
        [$c1, $c2] = Usuario::factory()->coordinador()->count(2)->sequence(['codigo' => 'C-001'], ['codigo' => 'C-002'])->create();
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);

        editarUsuario(adminPrincipal(), $lider, ['coordinador_id' => $c1->id])->assertSessionHasNoErrors();
        expect($lider->refresh()->coordinador_id)->toBe($c1->id);

        editarUsuario(adminPrincipal(), $lider, ['coordinador_id' => $c2->id])->assertSessionHasNoErrors();
        expect($lider->refresh()->coordinador_id)->toBe($c2->id);

        editarUsuario(adminPrincipal(), $lider, ['coordinador_id' => ''])->assertSessionHasNoErrors();
        expect($lider->refresh()->coordinador_id)->toBeNull()
            ->and(detallesDeAuditoria('usuario_editado'))->toBe([
                'L-001: coordinador: — → C-001',
                'L-001: coordinador: C-001 → C-002',
                'L-001: coordinador: C-002 → —',
            ]);
    });

    it('conserva el coordinador inactivo que ya tenía; uno nuevo debe estar activo', function () {
        $inactivo = Usuario::factory()->coordinador()->inactivo()->create();
        $suyo = Usuario::factory()->lider($inactivo)->create();
        $otro = Usuario::factory()->lider()->create();

        editarUsuario(adminPrincipal(), $suyo, ['telefono' => '3001234567'])->assertSessionHasNoErrors();
        expect($suyo->refresh()->coordinador_id)->toBe($inactivo->id);

        editarUsuario(adminPrincipal(), $otro, ['coordinador_id' => $inactivo->id])
            ->assertSessionHasErrors(['coordinador_id' => 'Elija un coordinador activo.']);
    });

    it('un encuestador nunca tiene coordinador', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coordinador)->create();

        editarUsuario(adminPrincipal(), $lider, ['rol' => 'encuestador', 'coordinador_id' => $coordinador->id])->assertSessionHasNoErrors();

        expect($lider->refresh()->rol)->toBe(Rol::Encuestador)->and($lider->coordinador_id)->toBeNull();
    });

    it('si otra edición toma el mismo código a la vez, responde con el error en el código', function () {
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        Usuario::updating(function (): void {
            // Simula otra edición simultánea que se queda con el código: el update choca con el índice único.
            DB::table('usuarios')->insert(['codigo' => 'ZONA-1', 'usuario' => 'x-carrera', 'nombre' => 'Carrera', 'password' => 'x', 'rol' => 'lider']);
        });

        editarUsuario(adminPrincipal(), $lider, ['codigo' => 'ZONA-1'])
            ->assertSessionHasErrors(['codigo' => 'El código ZONA-1 ya existe.']);
        Usuario::flushEventListeners();

        expect($lider->refresh()->codigo)->toBe('L-001');
    });

    it('un testigo no se edita desde Usuarios (404)', function () {
        editarUsuario(adminPrincipal(), Usuario::factory()->testigo()->create())->assertNotFound();
    });

    it('solo el administrador edita (403)', function (string $rol) {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coordinador)->create();
        $quien = $rol === 'coordinador' ? $coordinador : Usuario::factory()->{$rol}()->create();

        editarUsuario($quien, $lider, ['nombre' => 'Otro Nombre'])->assertForbidden();
    })->with(['coordinador', 'lider']);
});

describe('RN-20 Administradores y soporte', function () {
    it('un administrador no modifica a otro administrador (403)', function () {
        $otro = Usuario::factory()->admin()->create();

        editarUsuario(adminPrincipal(), $otro, ['activo' => false])->assertForbidden();

        expect($otro->refresh()->activo)->toBeTrue();
    });

    it('el soporte degrada y desactiva administradores, incluso al último de la campaña', function () {
        $soporte = Usuario::factory()->soporte()->create();

        editarUsuario($soporte, adminPrincipal(), ['rol' => 'coordinador', 'activo' => false])->assertSessionHasNoErrors();

        expect(adminPrincipal()->rol)->toBe(Rol::Coordinador)->and(adminPrincipal()->activo)->toBeFalse();
    });

    it('el soporte puede pasar a encuestador a quien tiene registros', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create();

        editarUsuario(Usuario::factory()->soporte()->create(), $lider, ['rol' => 'encuestador'])->assertSessionHasNoErrors();

        expect($lider->refresh()->rol)->toBe(Rol::Encuestador);
    });

    it('un administrador puede pasar a administrador a otro usuario; después ya no lo modifica', function () {
        $lider = Usuario::factory()->lider()->create();

        editarUsuario(adminPrincipal(), $lider, ['rol' => 'admin'])->assertSessionHasNoErrors();
        expect($lider->refresh()->rol)->toBe(Rol::Admin);

        editarUsuario(adminPrincipal(), $lider, ['nombre' => 'Otro Nombre'])->assertForbidden();
    });

    it('el soporte no se gestiona desde la pantalla, tampoco él mismo (404)', function () {
        $soporte = Usuario::factory()->soporte()->create();

        editarUsuario($soporte, $soporte, ['nombre' => 'Otro'])->assertNotFound();
        ingresarComo($soporte)->post(route('usuarios.restablecer', $soporte))->assertNotFound();
        ingresarComo($soporte)->post(route('usuarios.cerrar-sesiones', $soporte))->assertNotFound();
    });

    it('un administrador no puede editar al soporte (404)', function () {
        editarUsuario(adminPrincipal(), Usuario::factory()->soporte()->create(), ['nombre' => 'Otro'])->assertNotFound();
    });

    it('editar no cambia la marca de soporte', function () {
        $soporte = Usuario::factory()->soporte()->create();
        $lider = Usuario::factory()->lider()->create();

        editarUsuario($soporte, $lider, ['soporte' => true])->assertSessionHasNoErrors();

        expect($lider->refresh()->soporte)->toBeFalse();
    });
});

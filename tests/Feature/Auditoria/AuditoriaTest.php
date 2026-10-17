<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\File;

/**
 * @param  array<string, mixed>  $consulta
 * @return array<string, mixed>
 */
function auditoriaVista(Usuario $como, array $consulta = []): array
{
    return ingresarComo($como)->get(route('auditoria.index', $consulta))->assertOk()->viewData('page')['props'];
}

describe('RF-AUD-01 Consultar', function () {
    it('muestra las filas, de la más reciente a la más antigua, con fecha, usuario, etiqueta, detalle e IP', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001', 'nombre' => 'Admin Uno']);
        $primera = Auditoria::registrar($admin, 'exportacion', 'completo: 10 filas; sin filtros', '10.0.0.1');
        $segunda = Auditoria::registrar(null, 'login_fallido', 'usuario: nadie', '10.0.0.2')->refresh();

        $filas = auditoriaVista($admin)['filas'];

        expect($filas['total'])->toBe(2)
            ->and($filas['data'][0])->toBe(['id' => $segunda->id, 'fecha' => $segunda->fecha->toIso8601String(), 'usuario' => null, 'accion' => 'login_fallido', 'etiqueta' => 'Intento fallido', 'detalle' => 'usuario: nadie', 'ip' => '10.0.0.2'])
            ->and($filas['data'][1]['usuario'])->toBe(['codigo' => 'A-001', 'nombre' => 'Admin Uno'])
            ->and($filas['data'][1]['etiqueta'])->toBe('Exportación a Excel')
            ->and($primera->id)->toBeLessThan($segunda->id);
    });

    it('filtra por usuario y por acción; las listas traen solo lo que existe (sin el soporte en el selector)', function () {
        $admin = Usuario::factory()->admin()->create(['codigo' => 'A-001']);
        $lider = Usuario::factory()->lider()->create(['codigo' => 'L-001']);
        $soporte = Usuario::factory()->soporte()->create();
        Auditoria::registrar($lider, 'registro', 'referido #1');
        Auditoria::registrar($lider, 'inicio_sesion');
        Auditoria::registrar($admin, 'inicio_sesion');
        Auditoria::registrar($soporte, 'usuario_editado', 'A-002');

        $todo = auditoriaVista($admin);
        expect(array_column($todo['acciones'], 'accion'))->toBe(['inicio_sesion', 'registro', 'usuario_editado'])
            ->and(array_column($todo['acciones'], 'etiqueta'))->toBe(['Inicio de sesión', 'Registro', 'Usuario editado'])
            ->and(array_column($todo['usuarios'], 'codigo'))->toBe(['A-001', 'L-001'])
            ->and($todo['filas']['data'][0]['usuario']['codigo'])->toBe('SOPORTE');

        expect(auditoriaVista($admin, ['usuario' => $lider->id])['filas']['total'])->toBe(2)
            ->and(auditoriaVista($admin, ['accion' => 'inicio_sesion'])['filas']['total'])->toBe(2)
            ->and(auditoriaVista($admin, ['usuario' => $lider->id, 'accion' => 'registro'])['filas']['total'])->toBe(1)
            ->and(auditoriaVista($admin, ['accion' => 'inventada', 'usuario' => 'x'])['filtros'])->toBe(['usuario' => null, 'accion' => null]);
    });

    it('pagina de 100 en 100 y una página que no existe lleva a la última', function () {
        $admin = Usuario::factory()->admin()->create();
        foreach (range(1, 101) as $n) {
            Auditoria::registrar($admin, 'inicio_sesion');
        }

        expect(auditoriaVista($admin)['filas']['data'])->toHaveCount(100)
            ->and(auditoriaVista($admin, ['pagina' => 2])['filas']['data'])->toHaveCount(1);
        ingresarComo($admin)->get(route('auditoria.index', ['pagina' => 9]))->assertRedirect(route('auditoria.index', ['pagina' => 2]));
    });

    it('solo el administrador entra (los demás roles, 403)', function (string $rol) {
        ingresarComo(Usuario::factory()->{$rol}()->create())->get(route('auditoria.index'))->assertForbidden();
    })->with(['coordinador' => ['coordinador'], 'líder' => ['lider'], 'testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('el soporte la consulta como un administrador', function () {
        auditoriaVista(Usuario::factory()->soporte()->create());
    })->throwsNoExceptions();
});

describe('RF-AUD-02 Acciones y etiquetas', function () {
    it('toda acción que el código registra tiene su etiqueta en el catálogo', function () {
        $catalogo = array_keys((array) __('auditoria.acciones'));
        $acciones = [];

        foreach (File::allFiles(app_path()) as $archivo) {
            $codigo = $archivo->getContents();
            // Auditoria::registrar($quien, 'accion', …), los eventos de auditoría y las acciones en ternarias.
            preg_match_all("/registrar\\([^,]+,\\s*'([a-z0-9_]+)'/", $codigo, $directas);
            preg_match_all("/(?:Auditado|FichaModificada)::dispatch\\([^,]+,(?:[^,]+,)?\\s*'([a-z0-9_]+)'/", $codigo, $eventos);
            preg_match_all("/\\?\\s*'([a-z0-9_]+)'\\s*:\\s*'([a-z0-9_]+)'/", $codigo, $ternarias);
            preg_match_all("/\\\$accion\\s*=\\s*'([a-z0-9_]+)'/", $codigo, $variables);
            $acciones = [...$acciones, ...$directas[1], ...$eventos[1], ...$variables[1]];

            if (str_contains($codigo, 'Auditoria::registrar') || str_contains($codigo, 'Auditado::dispatch') || str_contains($codigo, 'FichaModificada::dispatch')) {
                $acciones = [...$acciones, ...$ternarias[1], ...$ternarias[2]];
            }
        }

        $acciones = array_values(array_unique(array_filter($acciones, fn (string $a): bool => ! in_array($a, ['rol', 'activo'], true))));

        expect(array_values(array_diff($acciones, $catalogo)))->toBe([])
            ->and(count($acciones))->toBeGreaterThan(30);
    });

    it('las etiquetas son las de la spec', function () {
        expect(__('auditoria.acciones.cruce_resuelto'))->toBe('Cruce resuelto')
            ->and(__('auditoria.acciones.testigo_activado'))->toBe('Testigo reactivado')
            ->and(__('auditoria.acciones.consulta_exportada'))->toBe('Consulta: descarga en Excel');
    });
});

describe('Auditoría fuera de una petición', function () {
    it('una acción por consola queda con la IP del propio servidor', function () {
        $fila = Auditoria::registrar(null, 'admin_creado_consola', 'A-001');

        expect($fila->ip)->toBe('127.0.0.1');
    });

    it('un ingreso fuera de una petición se audita sin tocar una sesión que no existe', function () {
        $lider = Usuario::factory()->lider()->create();

        event(new Login('web', $lider, false));

        expect(detallesDeAuditoria('inicio_sesion'))->toHaveCount(1)
            ->and($lider->refresh()->ultimo_acceso)->not->toBeNull();
    });
});

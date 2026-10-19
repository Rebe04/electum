<?php

declare(strict_types=1);

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;

/**
 * @param  array<string, mixed>  $consulta
 * @return TestResponse<Response>
 */
function verificarTelefono(Usuario $como, array $consulta): TestResponse
{
    return ingresarComo($como)->getJson(route('referidos.verificar-telefono', $consulta));
}

/**
 * Filas de Registros por id, con los filtros dados.
 *
 * @param  array<string, mixed>  $filtros
 * @return array<int, array<string, mixed>>
 */
function filasDeRegistros(Usuario $como, array $filtros = []): array
{
    $filas = [];

    ingresarComo($como)->get(route('referidos.index', $filtros))->assertOk()
        ->assertInertia(function (Assert $p) use (&$filas) {
            foreach ($p->toArray()['props']['filas']['data'] as $fila) {
                $filas[$fila['id']] = $fila;
            }
        });

    return $filas;
}

describe('RF-REF-12 Teléfono repetido: verificación en vivo', function () {
    it('avisa si otro registro activo tiene el teléfono con otra cédula, sin decir de quién', function () {
        $otro = Usuario::factory()->lider()->create(['codigo' => 'L-077', 'nombre' => 'Beto Ruiz']);
        Referido::factory()->de($otro)->create(['telefono' => '3001234567', 'cedula' => '111', 'nombre_completo' => 'María Gómez']);

        $respuesta = verificarTelefono(Usuario::factory()->lider()->create(), ['telefono' => '+57 300 123 4567', 'cedula' => '222']);

        $respuesta->assertOk()->assertExactJson(['repetido' => true]);
        $contenido = (string) $respuesta->getContent();
        expect($contenido)->not->toContain('L-077')
            ->and($contenido)->not->toContain('María')
            ->and($contenido)->not->toContain('111');
    });

    it('también cuenta un registro del mismo líder con otra cédula', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['telefono' => '3001234567', 'cedula' => '111']);

        verificarTelefono($lider, ['telefono' => '3001234567', 'cedula' => '222'])->assertExactJson(['repetido' => true]);
    });

    it('no avisa si es la misma persona (misma cédula), si nadie lo tiene o si solo lo tiene un descartado', function () {
        Referido::factory()->create(['telefono' => '3001234567', 'cedula' => '111']);
        Referido::factory()->descartado()->create(['telefono' => '3009999999', 'cedula' => '333']);
        $lider = Usuario::factory()->lider()->create();

        verificarTelefono($lider, ['telefono' => '3001234567', 'cedula' => '111'])->assertExactJson(['repetido' => false]);
        verificarTelefono($lider, ['telefono' => '3005550000', 'cedula' => '222'])->assertExactJson(['repetido' => false]);
        verificarTelefono($lider, ['telefono' => '3009999999', 'cedula' => '222'])->assertExactJson(['repetido' => false]);
    });

    it('sin cédula escrita, cualquier registro con ese teléfono cuenta', function () {
        Referido::factory()->create(['telefono' => '3001234567', 'cedula' => '111']);

        verificarTelefono(Usuario::factory()->lider()->create(), ['telefono' => '3001234567'])->assertExactJson(['repetido' => true]);
    });

    it('al editar excluye el propio registro; uno fuera del alcance es inexistente', function () {
        $lider = Usuario::factory()->lider()->create();
        $suyo = Referido::factory()->de($lider)->create(['telefono' => '3001234567', 'cedula' => '111']);
        $ajeno = Referido::factory()->create(['telefono' => '3007654321']);

        verificarTelefono($lider, ['telefono' => '3001234567', 'cedula' => '999', 'excluir' => $suyo->id])->assertExactJson(['repetido' => false]);
        verificarTelefono($lider, ['telefono' => '3001234567', 'excluir' => $ajeno->id])->assertNotFound();
    });

    it('rechaza un teléfono o una cédula no válidos con el error estándar', function (array $consulta, string $campo) {
        verificarTelefono(Usuario::factory()->lider()->create(), $consulta)
            ->assertUnprocessable()->assertJsonValidationErrors($campo);
    })->with([
        'teléfono corto' => [['telefono' => '300123'], 'telefono'],
        'teléfono vacío' => [['telefono' => ''], 'telefono'],
        'cédula con letras' => [['telefono' => '3001234567', 'cedula' => '12a45'], 'cedula'],
        'excluir no numérico' => [['telefono' => '3001234567', 'excluir' => 'abc'], 'excluir'],
    ]);

    it('el testigo y el encuestador no verifican', function (string $rol) {
        verificarTelefono(Usuario::factory()->{$rol}()->create(), ['telefono' => '3001234567'])->assertForbidden();
    })->with(['testigo', 'encuestador']);

    it('sin sesión responde 401', function () {
        getJson(route('referidos.verificar-telefono', ['telefono' => '3001234567']))->assertUnauthorized();
    });

    it('admite 120 consultas por minuto por usuario; la siguiente responde 429', function () {
        $caso = ingresarComo(Usuario::factory()->lider()->create());

        foreach (range(1, 120) as $intento) {
            $caso->getJson(route('referidos.verificar-telefono', ['telefono' => '3001234567']))->assertOk();
        }

        $caso->getJson(route('referidos.verificar-telefono', ['telefono' => '3001234567']))->assertTooManyRequests();
    });
});

describe('RF-REF-12 Teléfono repetido en Registros', function () {
    it('el supervisor ve la marca en los registros activos con el teléfono repetido', function () {
        $admin = Usuario::factory()->admin()->create();
        $a = Referido::factory()->create(['telefono' => '3001234567', 'cedula' => '111']);
        $b = Referido::factory()->create(['telefono' => '3001234567', 'cedula' => '222']);
        // La misma persona con otro líder es un duplicado, no un teléfono repetido.
        $c = Referido::factory()->create(['telefono' => '3007777777', 'cedula' => '333']);
        $d = Referido::factory()->create(['telefono' => '3007777777', 'cedula' => '333']);
        // Un descartado no cuenta.
        $e = Referido::factory()->create(['telefono' => '3008888888', 'cedula' => '444']);
        Referido::factory()->descartado()->create(['telefono' => '3008888888', 'cedula' => '555']);

        $filas = filasDeRegistros($admin);

        expect(array_map(fn (Referido $r): bool => $filas[$r->id]['telefono_repetido'], [$a, $b, $c, $d, $e]))
            ->toBe([true, true, false, false, false]);
    });

    it('el supervisor filtra por teléfono repetido', function () {
        $coordinador = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coordinador)->create();
        $a = Referido::factory()->de($lider)->create(['telefono' => '3001234567', 'cedula' => '111']);
        $b = Referido::factory()->de($lider)->create(['telefono' => '3001234567', 'cedula' => '222']);
        Referido::factory()->de($lider)->create(['telefono' => '3005550000', 'cedula' => '333']);

        Referido::factory()->de($lider)->descartado()->create(['telefono' => '3001234567', 'cedula' => '444']);

        expect(array_keys(filasDeRegistros($coordinador, ['telefono_repetido' => '1'])))->toBe([$b->id, $a->id])
            // Un descartado no lleva la marca: el filtro tampoco lo trae, aunque se pidan todos.
            ->and(array_keys(filasDeRegistros($coordinador, ['telefono_repetido' => '1', 'estado' => 'todos'])))->toBe([$b->id, $a->id]);
        ingresarComo($coordinador)->get(route('referidos.index', ['telefono_repetido' => '1']))
            ->assertInertia(fn (Assert $p) => $p->where('filtros.telefono_repetido', true));
    });

    it('el líder no ve la marca ni usa el filtro (RN-15)', function () {
        $lider = Usuario::factory()->lider()->create();
        $suyo = Referido::factory()->de($lider)->create(['telefono' => '3001234567', 'cedula' => '111']);
        Referido::factory()->create(['telefono' => '3001234567', 'cedula' => '222']);
        $otro = Referido::factory()->de($lider)->create(['telefono' => '3005550000', 'cedula' => '333']);

        $filas = filasDeRegistros($lider, ['telefono_repetido' => '1']);

        expect(array_keys($filas))->toBe([$otro->id, $suyo->id])
            ->and($filas[$suyo->id])->not->toHaveKey('telefono_repetido');
    });
});

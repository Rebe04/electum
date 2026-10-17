<?php

declare(strict_types=1);

use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;

/**
 * @param  array<string, mixed>  $consulta
 * @return TestResponse<Response>
 */
function verificarCedula(Usuario $como, array $consulta): TestResponse
{
    return ingresarComo($como)->getJson(route('referidos.verificar', $consulta));
}

describe('RF-REF-04 Verificar cédula', function () {
    it('responde nuevo cuando nadie tiene la cédula', function () {
        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1.234.567'])
            ->assertOk()->assertExactJson(['estado' => 'nuevo']);
    });

    it('responde propio cuando el mismo líder ya la tiene', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->create(['cedula' => '1234567']);

        verificarCedula($lider, ['cedula' => '01234567'])->assertOk()->assertExactJson(['estado' => 'propio']);
    });

    it('avisa duplicado sin decir con quién (la respuesta solo trae el estado)', function () {
        $otro = Usuario::factory()->lider()->create(['codigo' => 'L-077', 'nombre' => 'Beto Ruiz']);
        Referido::factory()->de($otro)->create(['cedula' => '1234567']);
        Referido::factory()->de(Usuario::factory()->lider()->create())->create(['cedula' => '1234567']);

        $respuesta = verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1234567']);

        $respuesta->assertOk()->assertExactJson(['estado' => 'duplicado']);
        $contenido = (string) $respuesta->getContent();
        expect($contenido)->not->toContain('L-077')
            ->and($contenido)->not->toContain('Beto');
    });

    it('los registros descartados no cuentan', function () {
        $lider = Usuario::factory()->lider()->create();
        Referido::factory()->de($lider)->descartado()->create(['cedula' => '1234567']);
        Referido::factory()->de(Usuario::factory()->lider()->create())->descartado()->create(['cedula' => '1234567']);

        verificarCedula($lider, ['cedula' => '1234567'])->assertExactJson(['estado' => 'nuevo']);
    });

    it('rechaza una cédula inválida con el error estándar', function (string $cedula) {
        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => $cedula])
            ->assertUnprocessable()->assertJsonValidationErrors('cedula');
    })->with(['corta' => ['12'], 'con letras' => ['12a45'], 'larga' => ['123456789012'], 'vacía' => ['']]);
});

describe('RF-REF-04 Verificar cédula al editar', function () {
    it('excluye el propio registro', function () {
        $lider = Usuario::factory()->lider()->create();
        $referido = Referido::factory()->de($lider)->create(['cedula' => '1234567']);

        verificarCedula($lider, ['cedula' => '1234567', 'excluir' => $referido->id])->assertExactJson(['estado' => 'nuevo']);
    });

    it('evalúa contra el líder del registro, no contra quien consulta', function () {
        $coord = Usuario::factory()->coordinador()->create();
        $lider = Usuario::factory()->lider($coord)->create();
        $editado = Referido::factory()->de($lider)->create(['cedula' => '1111111']);
        Referido::factory()->de($lider)->create(['cedula' => '2222222']);
        Referido::factory()->de($coord)->create(['cedula' => '3333333']);

        verificarCedula($coord, ['cedula' => '2222222', 'excluir' => $editado->id])->assertExactJson(['estado' => 'propio']);
        verificarCedula($coord, ['cedula' => '3333333', 'excluir' => $editado->id])->assertExactJson(['estado' => 'duplicado']);
    });

    it('un registro fuera del alcance se trata como inexistente', function () {
        $ajeno = Referido::factory()->de(Usuario::factory()->lider()->create())->create();

        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1234567', 'excluir' => $ajeno->id])->assertNotFound();
        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1234567', 'excluir' => 999999])->assertNotFound();
    });

    it('excluir debe ser un número de registro', function () {
        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1234567', 'excluir' => 'abc'])
            ->assertUnprocessable()->assertJsonValidationErrors('excluir');
    });
});

describe('RF-REF-04 Acceso y límite', function () {
    it('el testigo y el encuestador no verifican', function (string $rol) {
        verificarCedula(Usuario::factory()->{$rol}()->create(), ['cedula' => '1234567'])->assertForbidden();
    })->with(['testigo' => ['testigo'], 'encuestador' => ['encuestador']]);

    it('sin sesión responde 401', function () {
        getJson(route('referidos.verificar', ['cedula' => '1234567']))->assertUnauthorized();
    });

    it('admite 120 consultas por minuto por usuario; la siguiente responde 429 sin afectar a otro', function () {
        $lider = Usuario::factory()->lider()->create();
        $caso = ingresarComo($lider);

        foreach (range(1, 120) as $intento) {
            $caso->getJson(route('referidos.verificar', ['cedula' => '1234567']))->assertOk();
        }

        $caso->getJson(route('referidos.verificar', ['cedula' => '1234567']))->assertTooManyRequests();
        verificarCedula(Usuario::factory()->lider()->create(), ['cedula' => '1234567'])->assertOk();
    });
});

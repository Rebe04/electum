<?php

declare(strict_types=1);

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia as Assert;

/** @return array{encuestador: Usuario, abierta: Consulta, centro: Barrio, alto: Barrio} */
function escenarioMisBarrios(): array
{
    $encuestador = Usuario::factory()->encuestador()->create();
    $abierta = Consulta::factory()->create([
        'nombre' => 'Sondeo octubre',
        'candidatos' => ['Ana', 'Beto', 'En blanco', 'No sabe / No responde'],
        'problemas' => ['Empleo', 'Vías'],
    ]);
    $cerrada = Consulta::factory()->cerrada()->create();
    $centro = Barrio::factory()->create(['nombre' => 'Centro']);
    $alto = Barrio::factory()->create(['nombre' => 'Alto', 'activo' => false]);
    ConsultaAsignacion::factory()->create(['consulta_id' => $abierta->id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $centro->id, 'meta' => 30]);
    ConsultaAsignacion::factory()->create(['consulta_id' => $abierta->id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $alto->id, 'meta' => 10]);
    ConsultaAsignacion::factory()->create(['consulta_id' => $cerrada->id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $centro->id]);
    // Una consulta abierta sin asignaciones suyas no aparece.
    ConsultaAsignacion::factory()->create(['consulta_id' => Consulta::factory()->create()->id, 'barrio_id' => $centro->id]);
    // Su avance: 2 válidas en Centro (una anulada no cuenta) y una de otro encuestador que no cuenta.
    ConsultaRespuesta::factory()->count(2)->create(['consulta_id' => $abierta->id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $centro->id]);
    ConsultaRespuesta::factory()->anulada()->create(['consulta_id' => $abierta->id, 'encuestador_id' => $encuestador->id, 'barrio_id' => $centro->id]);
    ConsultaRespuesta::factory()->create(['consulta_id' => $abierta->id, 'barrio_id' => $centro->id]);

    return compact('encuestador', 'abierta', 'centro', 'alto');
}

/**
 * @param  array{encuestador: Usuario, abierta: Consulta, centro: Barrio, alto: Barrio}  $e
 * @return array<string, mixed>
 */
function misBarriosEsperado(array $e): array
{
    return [
        'consultas' => [[
            'id' => $e['abierta']->id,
            'nombre' => 'Sondeo octubre',
            'preguntas' => [
                ['campo' => 'intencion', 'titulo' => 'Si las elecciones fueran hoy, ¿por quién votaría?', 'opciones' => ['Ana', 'Beto', 'En blanco', 'No sabe / No responde']],
                ['campo' => 'segunda', 'titulo' => '¿Y su segunda opción?', 'opciones' => ['Ana', 'Beto', 'En blanco', 'Ninguna']],
                ['campo' => 'decision', 'titulo' => '¿Qué tan decidido está?', 'opciones' => ['Totalmente decidido', 'Puede cambiar', 'No ha decidido']],
                ['campo' => 'problema', 'titulo' => '¿Cuál es el problema más importante del municipio?', 'opciones' => ['Empleo', 'Vías']],
                ['campo' => 'edad', 'titulo' => 'Rango de edad', 'opciones' => ['18–29', '30–44', '45–59', '60 o más']],
            ],
            'barrios' => [
                ['id' => $e['alto']->id, 'nombre' => 'Alto', 'meta' => 10, 'hechas' => 0],
                ['id' => $e['centro']->id, 'nombre' => 'Centro', 'meta' => 30, 'hechas' => 2],
            ],
        ]],
    ];
}

describe('RF-CON-11 Mis barrios', function () {
    it('la página trae sus consultas abiertas con las 5 preguntas y su propio avance por barrio', function () {
        $e = escenarioMisBarrios();

        ingresarComo($e['encuestador'])->get(route('barrios.mios'))
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('MisBarrios/Index')
                ->where('datos', misBarriosEsperado($e)));
    });

    it('lo mismo en JSON para refrescar y para usar sin señal', function () {
        $e = escenarioMisBarrios();

        ingresarComo($e['encuestador'])->getJson(route('barrios.mios.datos'))
            ->assertOk()
            ->assertExactJson(misBarriosEsperado($e));
    });

    it('sin consultas abiertas asignadas llega vacío', function () {
        ingresarComo(Usuario::factory()->encuestador()->create())->getJson(route('barrios.mios.datos'))
            ->assertOk()->assertExactJson(['consultas' => []]);
    });

    it('es la pantalla de entrada del encuestador y su menú es Mis barrios, Ayuda y Mi cuenta (RN-18)', function () {
        $encuestador = Usuario::factory()->encuestador()->create();

        ingresarComo($encuestador)->get(route('inicio'))->assertRedirect('/mis-barrios');
        ingresarComo($encuestador)->get(route('cuenta'))->assertInertia(fn (Assert $p) => $p->where('menu', [
            ['id' => 'misbarrios', 'titulo' => 'Mis barrios', 'href' => '/mis-barrios'],
            ['id' => 'ayuda', 'titulo' => 'Ayuda', 'href' => '/ayuda'],
            ['id' => 'cuenta', 'titulo' => 'Mi cuenta', 'href' => '/cuenta'],
        ]));
    });

    it('nadie más entra a Mis barrios (403)', function (string $rol) {
        $usuario = $rol === 'testigo' ? testigoQueReporta() : Usuario::factory()->{$rol}()->create();

        ingresarComo($usuario)->get(route('barrios.mios'))->assertForbidden();
        ingresarComo($usuario)->getJson(route('barrios.mios.datos'))->assertForbidden();
    })->with(['admin', 'coordinador', 'lider', 'testigo']);

    it('el encuestador no ve referidos, informes, mapa, testigos, listas ni consultas (RN-18)', function (string $ruta) {
        ingresarComo(Usuario::factory()->encuestador()->create())->get(route($ruta))->assertForbidden();
    })->with(['referidos.index', 'informes.index', 'mapa.index', 'testigos.index', 'listas.index', 'consultas.index', 'diae.index', 'auditoria.index']);
});

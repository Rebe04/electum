<?php

declare(strict_types=1);

use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\ReporteMesa;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BaseLegado;

/**
 * Corre `legado:importar` y comprueba el resultado y los textos de la salida.
 *
 * @param  list<string>  $textos
 */
function importarLegado(BaseLegado $b, bool $simular = false, bool $exito = true, array $textos = []): void
{
    $codigo = Artisan::call('legado:importar', ['base' => $b->ruta, 'archivos' => $b->archivos, '--simular' => $simular]);
    $salida = Artisan::output();

    expect($codigo)->toBe($exito ? 0 : 1, $salida);

    foreach ($textos as $texto) {
        expect($salida)->toContain($texto);
    }
}

/**
 * Campaña pequeña del sistema anterior. Los municipios tienen IDs distintos a los de esta base, para
 * probar que se emparejan por nombre.
 *
 * @return array{sm: int, gr: int, central: int, norte: int, centro: int, bosque: int, mesa: int, apoyo: int, admin: int, c1: int, l1: int, l2: int, t1: int, e1: int, r1: int, r2: int, r3: int, tes1: int, tes2: int, azul: int, verde: int, rep1: int, con: int, resp1: int, resp2: int, aud1: int, foto_lider: string, foto_e14: string}
 */
function campanaLegado(BaseLegado $b): array
{
    sanMartin();
    granada();
    Responsabilidad::query()->firstOrCreate(['nombre' => 'Testigo de mesa']);

    $e = [];
    $e['sm'] = $b->municipio('Meta', 'San Martín', 900);
    $e['gr'] = $b->municipio('Meta', 'Granada', 901);
    $e['central'] = $b->lista('puesto', 'Colegio Central', ['municipio_id' => $e['sm'], 'mesas' => 4]);
    $e['norte'] = $b->lista('puesto', 'Escuela Norte', ['municipio_id' => $e['sm'], 'activo' => 0]);
    $e['centro'] = $b->lista('barrio', 'Centro');
    $e['bosque'] = $b->lista('barrio', 'El Bosque');
    $e['mesa'] = $b->lista('responsabilidad', 'Testigo de mesa');
    $e['apoyo'] = $b->lista('responsabilidad', 'Apoyo logístico');
    $e['foto_lider'] = $b->foto('lideres', 'png');
    $e['foto_e14'] = $b->foto('e14');

    $e['admin'] = $b->insertar('usuarios', ['codigo' => 'A-001', 'usuario' => 'admin', 'rol' => 'admin', 'nombre' => 'Administrador',
        'creado_en' => '2026-05-01 14:03:22', 'ultimo_acceso' => '2026-10-17 22:10:05', 'intentos_fallidos' => 3, 'bloqueado_hasta' => '2026-10-18 00:00:00']);
    $e['c1'] = $b->insertar('usuarios', ['codigo' => 'C-001', 'usuario' => 'coord1', 'rol' => 'coordinador']);
    $e['l1'] = $b->insertar('usuarios', ['codigo' => 'L-001', 'usuario' => 'lider1', 'coordinador_id' => $e['c1'], 'cedula' => '1121000001',
        'municipio_id' => $e['sm'], 'puesto_id' => $e['central'], 'mesa' => '3', 'barrio_id' => $e['centro'], 'foto' => $e['foto_lider'],
        'autorizacion_datos' => 1, 'ficha_actualizada' => '2026-09-01 12:00:00', 'cambiar_clave' => 1]);
    $e['l2'] = $b->insertar('usuarios', ['codigo' => 'L-002', 'usuario' => 'lider2', 'coordinador_id' => $e['c1'], 'activo' => 0]);
    $e['t1'] = $b->insertar('usuarios', ['codigo' => 'T-001', 'usuario' => 'testigo1', 'rol' => 'testigo']);
    $e['e1'] = $b->insertar('usuarios', ['codigo' => 'E-001', 'usuario' => 'encuestador1', 'rol' => 'encuestador']);

    $e['r1'] = $b->insertar('referidos', ['cedula' => '40000001', 'municipio_id' => $e['sm'], 'puesto_id' => $e['central'], 'mesa' => '2',
        'barrio_id' => $e['centro'], 'lider_id' => $e['l1'], 'registrado_por' => $e['l1'], 'autorizacion_datos' => 1, 'creado_en' => '2026-06-01 15:00:00']);
    $e['r2'] = $b->insertar('referidos', ['cedula' => '40000001', 'municipio_id' => $e['sm'], 'puesto_id' => $e['central'], 'mesa' => '',
        'barrio_id' => $e['bosque'], 'lider_id' => $e['l2'], 'registrado_por' => $e['c1']]);
    $e['r3'] = $b->insertar('referidos', ['cedula' => '40000003', 'municipio_id' => $e['gr'], 'puesto_texto' => 'Colegio de Granada',
        'barrio_id' => $e['centro'], 'lider_id' => $e['l1'], 'registrado_por' => $e['l1'], 'estado' => 'descartado',
        'motivo_descarte' => 'Repetido', 'actualizado_en' => '2026-06-02 10:00:00', 'actualizado_por' => $e['c1']]);

    $e['tes1'] = $b->insertar('testigos', ['cedula' => '70000001', 'puesto_id' => $e['central'], 'mesas' => '1, 2', 'responsabilidad_id' => $e['mesa'],
        'registrado_por' => $e['c1'], 'usuario_id' => $e['t1']]);
    $e['tes2'] = $b->insertar('testigos', ['cedula' => '70000002', 'puesto_id' => $e['norte'], 'mesas' => '', 'responsabilidad_id' => $e['apoyo'],
        'registrado_por' => $e['admin'], 'activo' => 0]);

    $e['azul'] = $b->insertar('candidatos', ['nombre' => 'Azul', 'orden' => 1]);
    $e['verde'] = $b->insertar('candidatos', ['nombre' => 'Verde', 'orden' => 2]);
    $e['rep1'] = $b->insertar('reportes_mesa', ['testigo_id' => $e['tes1'], 'puesto_id' => $e['central'], 'mesa' => 1, 'sufragantes' => 90,
        'votos_urna' => 88, 'blanco' => 3, 'nulos' => 2, 'no_marcados' => 3, 'foto' => $e['foto_e14'], 'cliente_id' => 'abc-1',
        'enviado_por' => $e['t1'], 'creado_en' => '2026-10-25 21:00:00.123']);
    $b->insertar('reporte_votos', ['reporte_id' => $e['rep1'], 'candidato_id' => $e['azul'], 'votos' => 50]);
    $b->insertar('reporte_votos', ['reporte_id' => $e['rep1'], 'candidato_id' => $e['verde'], 'votos' => 30]);

    $e['con'] = $b->insertar('consultas', ['creada_por' => $e['admin'], 'creada_en' => '2026-10-01 13:00:00']);
    $b->insertar('consulta_asignaciones', ['consulta_id' => $e['con'], 'encuestador_id' => $e['e1'], 'barrio_id' => $e['centro'], 'meta' => 20]);
    $e['resp1'] = $b->insertar('consulta_respuestas', ['consulta_id' => $e['con'], 'encuestador_id' => $e['e1'], 'barrio_id' => $e['centro'],
        'cliente_id' => 'uuid-1', 'capturada_en' => '2026-10-10 15:00:00', 'recibida_en' => '2026-10-10 15:02:00']);
    $e['resp2'] = $b->insertar('consulta_respuestas', ['consulta_id' => $e['con'], 'encuestador_id' => $e['e1'], 'barrio_id' => $e['centro'],
        'cliente_id' => 'uuid-2', 'anulada' => 1, 'motivo_anulacion' => 'Repetida', 'anulada_por' => $e['admin']]);

    $e['aud1'] = $b->insertar('auditoria', ['fecha' => '2026-10-17 22:10:05', 'usuario_id' => $e['admin'], 'accion' => 'inicio_sesion', 'ip' => '190.1.2.3']);
    $b->insertar('auditoria', ['usuario_id' => $e['l1'], 'accion' => 'registro', 'detalle' => 'referido #1, cédula 40000001']);
    $b->insertar('sesiones', ['token_hash' => 'x', 'usuario_id' => $e['admin']]);

    return $e;
}

describe('RF-SIS-09 Migración desde el sistema anterior', function () {
    it('importa la campaña completa, con sus IDs, relaciones, fechas en UTC y fotos', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);

        importarLegado($b);

        $l1 = Usuario::query()->findOrFail($e['l1']);
        expect($l1->only(['codigo', 'usuario', 'cedula', 'mesa', 'autorizacion_datos', 'cambiar_clave', 'activo']))->toBe([
            'codigo' => 'L-001', 'usuario' => 'lider1', 'cedula' => '1121000001', 'mesa' => '3',
            'autorizacion_datos' => true, 'cambiar_clave' => true, 'activo' => true,
        ])
            ->and($l1->coordinador_id)->toBe($e['c1'])
            ->and($l1->municipio_id)->toBe(sanMartin()->id)
            ->and($l1->puesto_id)->toBe($e['central'])
            ->and($l1->barrio_id)->toBe($e['centro'])
            ->and($l1->foto)->toBe('fotos/'.$e['foto_lider'])
            ->and(DB::table('usuarios')->where('id', $e['l1'])->value('password'))->toBe(HEREDADA_CLAVE)
            ->and($l1->ficha_actualizada?->utc()->toDateTimeString())->toBe('2026-09-01 12:00:00')
            ->and(Usuario::query()->findOrFail($e['admin'])->ultimo_acceso?->utc()->toDateTimeString())->toBe('2026-10-17 22:10:05')
            ->and(Usuario::query()->findOrFail($e['l2'])->activo)->toBeFalse();

        Storage::disk('local')->assertExists('fotos/'.$e['foto_lider']);
        Storage::disk('local')->assertExists($e['foto_e14']);
        expect(Storage::disk('local')->get('fotos/'.$e['foto_lider']))->toBe(BaseLegado::imagen('png'))
            ->and(Storage::disk('local')->getVisibility($e['foto_e14']))->toBe('private');

        expect(Puesto::query()->findOrFail($e['central'])->only(['nombre', 'municipio_id', 'mesas', 'activo']))
            ->toBe(['nombre' => 'Colegio Central', 'municipio_id' => sanMartin()->id, 'mesas' => 4, 'activo' => true])
            ->and(Puesto::query()->findOrFail($e['norte'])->activo)->toBeFalse()
            ->and(Barrio::query()->orderBy('id')->pluck('nombre', 'id')->all())->toBe([$e['centro'] => 'Centro', $e['bosque'] => 'El Bosque'])
            // El sistema anterior no tenía barrios por municipio: quedan en el de la campaña.
            ->and(Barrio::query()->distinct()->pluck('municipio_id')->all())->toBe([sanMartin()->id]);

        $r1 = Referido::query()->findOrFail($e['r1']);
        $r3 = Referido::query()->findOrFail($e['r3']);
        expect($r1->only(['cedula', 'mesa', 'lider_id', 'registrado_por', 'autorizacion_datos']))
            ->toBe(['cedula' => '40000001', 'mesa' => '2', 'lider_id' => $e['l1'], 'registrado_por' => $e['l1'], 'autorizacion_datos' => true])
            ->and($r1->creado_en->utc()->toDateTimeString())->toBe('2026-06-01 15:00:00')
            ->and(Referido::query()->findOrFail($e['r2'])->mesa)->toBeNull()
            ->and($r3->only(['municipio_id', 'puesto_id', 'puesto_texto', 'motivo_descarte', 'actualizado_por']))
            ->toBe(['municipio_id' => granada()->id, 'puesto_id' => null, 'puesto_texto' => 'Colegio de Granada', 'motivo_descarte' => 'Repetido', 'actualizado_por' => $e['c1']]);

        $tes1 = Testigo::query()->findOrFail($e['tes1']);
        $apoyo = Responsabilidad::query()->where('nombre', 'Apoyo logístico')->sole();
        expect($tes1->mesas)->toBe([1, 2])
            ->and($tes1->usuario_id)->toBe($e['t1'])
            ->and($tes1->responsabilidad_id)->toBe(Responsabilidad::query()->where('nombre', 'Testigo de mesa')->value('id'))
            ->and(Testigo::query()->findOrFail($e['tes2'])->only(['mesas', 'activo', 'responsabilidad_id']))
            ->toBe(['mesas' => null, 'activo' => false, 'responsabilidad_id' => $apoyo->id]);

        $rep = ReporteMesa::query()->findOrFail($e['rep1']);
        expect($rep->only(['testigo_id', 'puesto_id', 'mesa', 'sufragantes', 'votos_urna', 'blanco', 'nulos', 'no_marcados', 'foto', 'cliente_id']))
            ->toBe(['testigo_id' => $e['tes1'], 'puesto_id' => $e['central'], 'mesa' => 1, 'sufragantes' => 90, 'votos_urna' => 88,
                'blanco' => 3, 'nulos' => 2, 'no_marcados' => 3, 'foto' => $e['foto_e14'], 'cliente_id' => 'abc-1'])
            ->and($rep->creado_en->utc()->format('Y-m-d H:i:s.v'))->toBe('2026-10-25 21:00:00.123')
            ->and(DB::table('reporte_votos')->orderBy('candidato_id')->pluck('votos', 'candidato_id')->all())->toBe([$e['azul'] => 50, $e['verde'] => 30])
            ->and(Candidato::query()->orderBy('id')->pluck('nombre')->all())->toBe(['Azul', 'Verde']);

        $con = Consulta::query()->findOrFail($e['con']);
        $con->load('preguntas.opciones');
        expect($con->preguntas->pluck('clave')->all())->toBe(['intencion', 'segunda', 'decision', 'problema', 'edad'])
            ->and($con->preguntas[0]->opciones->pluck('texto')->all())->toBe(['Azul', 'Verde', 'En blanco', 'No sabe / No responde'])
            ->and($con->preguntas[1]->opciones->pluck('texto')->all())->toBe(['Azul', 'Verde', 'En blanco', 'Ninguna'])
            ->and($con->preguntas[3]->opciones->pluck('texto')->all())->toBe(['Empleo', 'Vías'])
            ->and($con->preguntaPrincipal()?->clave)->toBe('intencion')
            ->and($con->opcionCampana()?->texto)->toBe('Azul')
            ->and(ConsultaRespuesta::query()->findOrFail($e['resp1'])->valores()->with('opcion')->get()->map(fn ($v) => $v->opcion->texto)->sort()->values()->all())
            ->toBe(['30–44', 'Azul', 'Empleo', 'Puede cambiar', 'Verde'])
            ->and(DB::table('consulta_asignaciones')->first(['encuestador_id', 'barrio_id', 'meta']))
            ->toEqual((object) ['encuestador_id' => $e['e1'], 'barrio_id' => $e['centro'], 'meta' => 20])
            ->and(ConsultaRespuesta::query()->findOrFail($e['resp2'])->only(['anulada', 'motivo_anulacion', 'anulada_por']))
            ->toBe(['anulada' => true, 'motivo_anulacion' => 'Repetida', 'anulada_por' => $e['admin']])
            ->and(ConsultaRespuesta::query()->findOrFail($e['resp1'])->capturada_en->utc()->toDateTimeString())->toBe('2026-10-10 15:00:00');

        expect(Auditoria::query()->findOrFail($e['aud1'])->only(['accion', 'ip', 'usuario_id']))
            ->toBe(['accion' => 'inicio_sesion', 'ip' => '190.1.2.3', 'usuario_id' => $e['admin']])
            ->and(Auditoria::query()->latest('id')->first()?->accion)->toBe('migracion_legado')
            ->and(DB::table('sessions')->count())->toBe(0);
    });

    it('ajusta las secuencias: lo nuevo sigue después de lo importado', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);

        importarLegado($b);

        expect(Usuario::factory()->create(['codigo' => 'L-999', 'usuario' => 'l-999'])->id)->toBeGreaterThan($e['e1'])
            ->and(Barrio::query()->create(['nombre' => 'Nuevo', 'municipio_id' => sanMartin()->id])->id)->toBe($e['bosque'] + 1)
            ->and(Puesto::query()->create(['nombre' => 'Nuevo', 'municipio_id' => sanMartin()->id])->id)->toBe($e['norte'] + 1)
            ->and(Auditoria::registrar(null, 'inicio_sesion')->id)->toBeGreaterThan($e['aud1'] + 1);
    });

    it('imprime los conteos y las cifras del resumen del sistema anterior junto a las de aquí', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        campanaLegado($b);

        importarLegado($b, textos: ['Referidos', 'Personas duplicadas', 'Las cifras coinciden']);

        expect(detallesDeAuditoria('migracion_legado')[0])->toContain('6 usuarios')->toContain('3 referidos');
    });

    it('--simular revisa todo, informa y deshace, sin copiar fotos', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);

        importarLegado($b, simular: true, textos: ['Simulación']);

        expect(Usuario::query()->count())->toBe(0)
            ->and(Referido::query()->count())->toBe(0)
            ->and(Auditoria::query()->count())->toBe(0);
        Storage::disk('local')->assertMissing($e['foto_e14']);
    });

    it('rechaza una base de otra versión sin tocar nada', function () {
        $b = new BaseLegado;
        campanaLegado($b);
        $b->exec('PRAGMA user_version = 3');

        importarLegado($b, exito: false, textos: ['versión 3']);

        expect(Usuario::query()->count())->toBe(0);
    });

    it('rechaza un archivo que no es una base del sistema anterior', function () {
        $ruta = tempnam(sys_get_temp_dir(), 'no-es-base');
        file_put_contents($ruta, 'hola');

        expect(Artisan::call('legado:importar', ['base' => $ruta, 'archivos' => sys_get_temp_dir()]))->toBe(1)
            ->and(Artisan::call('legado:importar', ['base' => '/no/existe.db', 'archivos' => sys_get_temp_dir()]))->toBe(1);
    });

    it('rechaza una instalación que ya tiene datos de campaña', function () {
        $b = new BaseLegado;
        campanaLegado($b);
        Usuario::factory()->admin()->create();

        importarLegado($b, exito: false, textos: ['ya tiene datos']);

        expect(Usuario::query()->count())->toBe(1);
    });

    it('rechaza un municipio usado que no existe aquí', function () {
        $b = new BaseLegado;
        campanaLegado($b);
        $otro = $b->municipio('Meta', 'Pueblo Inventado');
        $b->exec("UPDATE referidos SET municipio_id = {$otro}");

        importarLegado($b, exito: false, textos: ['Pueblo Inventado']);

        expect(Referido::query()->count())->toBe(0);
    });

    it('ante un error a mitad de camino no deja nada a medias', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        campanaLegado($b);
        $b->exec("UPDATE testigos SET mesas = '1, dos' WHERE cedula = '70000001'");

        importarLegado($b, exito: false, textos: ['dos']);

        expect(Usuario::query()->count())->toBe(0)
            ->and(Referido::query()->count())->toBe(0)
            ->and(Puesto::query()->count())->toBe(0);
    });

    it('une puestos y barrios que solo difieren en mayúsculas y reapunta todo lo que los usa', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $central2 = $b->lista('puesto', 'COLEGIO CENTRAL', ['municipio_id' => $e['sm'], 'mesas' => 9]);
        $centro2 = $b->lista('barrio', 'centro');
        $b->exec("UPDATE referidos SET puesto_id = {$central2}, barrio_id = {$centro2} WHERE id = {$e['r2']}");
        $b->exec("UPDATE usuarios SET puesto_id = {$central2}, barrio_id = {$centro2} WHERE id = {$e['l1']}");
        $b->exec("UPDATE testigos SET puesto_id = {$central2} WHERE id = {$e['tes2']}");
        // El mismo testigo reportó la mesa 1 en los dos puestos: queda el reporte más reciente.
        $repViejo = $b->insertar('reportes_mesa', ['testigo_id' => $e['tes1'], 'puesto_id' => $central2, 'mesa' => 1, 'votos_urna' => 70,
            'enviado_por' => $e['t1'], 'creado_en' => '2026-10-25 20:00:00.000']);
        $b->insertar('reporte_votos', ['reporte_id' => $repViejo, 'candidato_id' => $e['azul'], 'votos' => 1]);
        $repOtraMesa = $b->insertar('reportes_mesa', ['testigo_id' => $e['tes1'], 'puesto_id' => $central2, 'mesa' => 2, 'votos_urna' => 10,
            'enviado_por' => $e['t1']]);
        $b->insertar('consulta_asignaciones', ['consulta_id' => $e['con'], 'encuestador_id' => $e['e1'], 'barrio_id' => $centro2, 'meta' => 15]);
        $b->exec("UPDATE consulta_respuestas SET barrio_id = {$centro2} WHERE id = {$e['resp1']}");

        importarLegado($b, textos: ['COLEGIO CENTRAL', 'centro']);

        expect(Puesto::query()->pluck('mesas', 'id')->all())->toBe([$e['central'] => 9, $e['norte'] => null])
            ->and(Barrio::query()->pluck('id')->all())->toBe([$e['centro'], $e['bosque']])
            ->and(Referido::query()->findOrFail($e['r2'])->only(['puesto_id', 'barrio_id']))->toBe(['puesto_id' => $e['central'], 'barrio_id' => $e['centro']])
            ->and(Usuario::query()->findOrFail($e['l1'])->only(['puesto_id', 'barrio_id']))->toBe(['puesto_id' => $e['central'], 'barrio_id' => $e['centro']])
            ->and(Testigo::query()->findOrFail($e['tes2'])->puesto_id)->toBe($e['central'])
            ->and(ReporteMesa::query()->orderBy('id')->pluck('mesa', 'id')->all())->toBe([$e['rep1'] => 1, $repOtraMesa => 2])
            ->and(DB::table('reporte_votos')->where('reporte_id', $repViejo)->count())->toBe(0)
            ->and(DB::table('consulta_asignaciones')->pluck('meta')->all())->toBe([35])
            ->and(ConsultaRespuesta::query()->findOrFail($e['resp1'])->barrio_id)->toBe($e['centro']);
    });

    it('une candidatos que solo difieren en mayúsculas y suma sus votos', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $azul2 = $b->insertar('candidatos', ['nombre' => 'AZUL', 'orden' => 5]);
        $b->insertar('reporte_votos', ['reporte_id' => $e['rep1'], 'candidato_id' => $azul2, 'votos' => 7]);

        importarLegado($b, textos: ['AZUL']);

        expect(Candidato::query()->orderBy('id')->pluck('nombre', 'id')->all())->toBe([$e['azul'] => 'Azul', $e['verde'] => 'Verde'])
            ->and(DB::table('reporte_votos')->where('candidato_id', $e['azul'])->value('votos'))->toBe(57);
    });

    it('limpia los textos que PostgreSQL o este esquema no aceptan y lo informa', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $b->exec("UPDATE referidos SET nombre_completo = 'Ana' || char(0) || 'María', mesa = '   ' WHERE id = {$e['r1']}");
        $b->exec("UPDATE auditoria SET ip = '".str_repeat('a', 60)."' WHERE id = {$e['aud1']}");
        $b->exec("UPDATE reportes_mesa SET observaciones = '".str_repeat('x', 600)."' WHERE id = {$e['rep1']}");
        $b->exec("UPDATE consulta_respuestas SET motivo_anulacion = NULL WHERE id = {$e['resp2']}");

        importarLegado($b, textos: ['Se recortó']);

        expect(Referido::query()->findOrFail($e['r1'])->only(['nombre_completo', 'mesa']))->toBe(['nombre_completo' => 'AnaMaría', 'mesa' => null])
            ->and(Auditoria::query()->findOrFail($e['aud1'])->ip)->toBe(str_repeat('a', 45))
            ->and(mb_strlen((string) ReporteMesa::query()->findOrFail($e['rep1'])->observaciones))->toBe(500)
            ->and(ConsultaRespuesta::query()->findOrFail($e['resp2'])->motivo_anulacion)->toBe(__('legado.sin_motivo'));
    });

    it('informa las fotos que faltan y no copia lo que no es una imagen', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        unlink($b->archivos.'/'.$e['foto_e14']);
        file_put_contents($b->archivos.'/'.$e['foto_lider'], '<?php echo 1;');

        importarLegado($b, textos: [$e['foto_e14'], $e['foto_lider']]);

        Storage::disk('local')->assertMissing('fotos/'.$e['foto_lider']);
        expect(Usuario::query()->findOrFail($e['l1'])->foto)->toBeNull()
            ->and(ReporteMesa::query()->findOrFail($e['rep1'])->foto)->toBe($e['foto_e14']);
    });

    it('nunca copia un archivo fuera de la carpeta de fotos', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $b->exec("UPDATE usuarios SET foto = 'lideres/../../referenciados.db' WHERE id = {$e['l1']}");

        importarLegado($b, exito: false, textos: ['no es válida']);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('topa en 5.000 las metas sumadas y deja sin número de mesas un puesto fuera de 1 a 500', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $centro2 = $b->lista('barrio', 'CENTRO');
        $b->exec('UPDATE consulta_asignaciones SET meta = 4000');
        $b->insertar('consulta_asignaciones', ['consulta_id' => $e['con'], 'encuestador_id' => $e['e1'], 'barrio_id' => $centro2, 'meta' => 3000]);
        $b->exec("UPDATE listas SET mesas = 900 WHERE id = {$e['central']}");

        importarLegado($b, textos: ['5.000', 'fuera de 1 a 500']);

        expect(DB::table('consulta_asignaciones')->pluck('meta')->all())->toBe([5000])
            ->and(Puesto::query()->findOrFail($e['central'])->mesas)->toBeNull();
    });

    it('se detiene sin guardar nada ante datos que no se pueden pasar', function (string $sql, string $texto) {
        Storage::fake('local');
        $b = new BaseLegado;
        campanaLegado($b);
        $b->exec($sql);

        importarLegado($b, exito: false, textos: [$texto]);

        expect(Usuario::query()->count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'cédula más larga que el máximo' => ["UPDATE referidos SET cedula = '123456789012' WHERE cedula = '40000003'", 'cedula'],
        'fecha que no se entiende' => ["UPDATE referidos SET creado_en = 'ayer' WHERE cedula = '40000003'", 'ayer'],
        'opciones de consulta que no son una lista' => ["UPDATE consultas SET candidatos = '{\"a\": 1}'", 'candidatos'],
        'testigo con más mesas de las permitidas' => ["UPDATE testigos SET mesas = '1-999' WHERE cedula = '70000001'", '1-999'],
    ]);

    it('no sigue un enlace que apunta fuera de la carpeta de fotos', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        $afuera = tempnam(sys_get_temp_dir(), 'secreto');
        file_put_contents($afuera, BaseLegado::imagen('png'));
        unlink($b->archivos.'/'.$e['foto_lider']);
        symlink($afuera, $b->archivos.'/'.$e['foto_lider']);

        importarLegado($b, textos: [$e['foto_lider']]);

        Storage::disk('local')->assertMissing('fotos/'.$e['foto_lider']);
        expect(Usuario::query()->findOrFail($e['l1'])->foto)->toBeNull();
    });

    it('si una foto no se puede copiar, deshace todo y borra las que alcanzó a copiar', function () {
        Storage::fake('local');
        $b = new BaseLegado;
        $e = campanaLegado($b);
        // Un directorio donde va la foto del E-14: la escritura falla después de copiar la de la ficha.
        Storage::disk('local')->makeDirectory($e['foto_e14']);

        importarLegado($b, exito: false, textos: ['No se pudo copiar']);

        expect(Usuario::query()->count())->toBe(0);
        Storage::disk('local')->assertMissing('fotos/'.$e['foto_lider']);
    });

    it('rechaza dos cuentas que aquí serían la misma (usuario sin distinguir mayúsculas)', function () {
        $b = new BaseLegado;
        campanaLegado($b);
        $b->insertar('usuarios', ['codigo' => 'L-900', 'usuario' => 'JOSÉ']);
        $b->insertar('usuarios', ['codigo' => 'L-901', 'usuario' => 'josé']);

        importarLegado($b, exito: false, textos: ['josé']);
    });
});

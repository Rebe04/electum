<?php

declare(strict_types=1);

namespace App\Actions\Migracion;

use App\Enums\Rol;
use App\Exceptions\LegadoInvalido;
use App\Exceptions\MesasInvalidas;
use App\Models\Auditoria;
use App\Support\MesasParser;
use App\Support\Migracion\InformeMigracion;
use App\Support\MunicipioPredeterminado;
use App\Support\PreguntasConsulta;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Pdo\Sqlite;
use stdClass;
use Throwable;

/**
 * RF-SIS-09 (doc 10): pasa a esta versión los datos de una campaña del sistema anterior (SQLite,
 * esquema 4). Lee la base anterior en solo lectura y escribe todo en una transacción: ante cualquier
 * error no queda nada. Conserva los IDs (los puestos y barrios, el de su fila en `listas`) y resuelve
 * lo que el sistema anterior permitía y este no, dejándolo en el informe.
 */
final class ImportarLegado
{
    public const int VERSION = 4;

    private const int LOTE = 500;

    private const string CONEXION = 'legado';

    /** Tablas del sistema anterior que se leen. */
    private const array ORIGEN = [
        'municipios', 'listas', 'usuarios', 'referidos', 'auditoria', 'testigos', 'candidatos',
        'reportes_mesa', 'reporte_votos', 'consultas', 'consulta_asignaciones', 'consulta_respuestas',
    ];

    /** Tablas de campaña que deben estar vacías aquí. */
    private const array DESTINO = [
        'usuarios', 'puestos', 'barrios', 'referidos', 'testigos', 'candidatos', 'reportes_mesa',
        'consultas', 'consulta_respuestas', 'auditoria',
    ];

    /** Tablas con `id` serial cuya secuencia se ajusta al final. */
    private const array SECUENCIAS = [
        'puestos', 'barrios', 'responsabilidades', 'usuarios', 'referidos', 'testigos', 'candidatos',
        'reportes_mesa', 'consultas', 'consulta_respuestas', 'auditoria',
    ];

    /** Rutas de fotos que escribía el sistema anterior. */
    private const string FOTO = '/^(lideres|e14)\/[a-f0-9]{32}\.(jpg|png|webp)$/D';

    private Connection $legado;

    private InformeMigracion $informe;

    private string $archivos;

    /** @var array<int, int> municipio anterior → municipio de aquí */
    private array $municipios = [];

    /** @var array<int, array<string, array{id: int, opciones: array<string, int>}>> preguntas de cada consulta, por clave */
    private array $preguntas = [];

    /** @var array<int, int> fila de `listas` → puesto que queda */
    private array $puestos = [];

    /** @var array<int, int> */
    private array $barrios = [];

    /** @var array<int, int> */
    private array $responsabilidades = [];

    /** @var array<int, int> */
    private array $candidatos = [];

    /** @var array<int, true> reportes que no pasan (unión de puestos) */
    private array $reportesDescartados = [];

    /** @var array<string, string> ruta de aquí → archivo del sistema anterior */
    private array $fotos = [];

    /** @var list<string> fotos ya escritas en esta corrida (se borran si algo falla) */
    private array $copiadas = [];

    public function handle(string $base, string $archivos, bool $simular = false): InformeMigracion
    {
        $this->informe = new InformeMigracion($simular);
        $this->municipios = $this->puestos = $this->barrios = $this->responsabilidades = $this->candidatos = [];
        $this->reportesDescartados = [];
        $this->fotos = [];
        $this->copiadas = [];
        $this->archivos = $this->carpeta($archivos);
        $this->legado = $this->abrir($base);

        try {
            $this->revisarOrigen();
            $this->revisarDestino();

            DB::beginTransaction();

            try {
                $this->importar();

                if ($simular) {
                    DB::rollBack();
                } else {
                    $this->copiarFotos();
                    DB::commit();
                }
            } catch (Throwable $e) {
                DB::rollBack();
                // Nada a medias: tampoco quedan las fotos que alcanzaron a copiarse.
                Storage::disk('local')->delete($this->copiadas);

                throw $e;
            }

            if (! $simular) {
                $this->analizar();
            }
        } finally {
            DB::purge(self::CONEXION);
        }

        return $this->informe;
    }

    private function importar(): void
    {
        $this->emparejarMunicipios();
        $this->listas();
        $this->usuarios();
        $this->referidos();
        $this->testigos();
        $this->candidatos();
        $this->reportes();
        $this->consultas();
        $this->auditoria();
        $this->ajustarSecuencias();
        $this->contar();
        $this->compararCifras();

        Auditoria::registrar(null, 'migracion_legado', $this->informe->detalle());
    }

    // ── Origen y destino ────────────────────────────────────────────────────────────────────────

    private function carpeta(string $ruta): string
    {
        $real = realpath($ruta);

        if ($real === false || ! is_dir($real)) {
            throw LegadoInvalido::por('carpeta', ['ruta' => $ruta]);
        }

        return $real;
    }

    private function abrir(string $base): Connection
    {
        if (! is_file($base) || ! is_readable($base)) {
            throw LegadoInvalido::por('no_existe', ['ruta' => $base]);
        }

        if (file_get_contents($base, false, null, 0, 16) !== "SQLite format 3\0") {
            throw LegadoInvalido::por('no_es_base', ['ruta' => $base]);
        }

        config(['database.connections.'.self::CONEXION => [
            'driver' => 'sqlite',
            'database' => $base,
            'prefix' => '',
            'foreign_key_constraints' => false,
            'options' => [Sqlite::ATTR_OPEN_FLAGS => Sqlite::OPEN_READONLY],
        ]]);
        DB::purge(self::CONEXION);

        return DB::connection(self::CONEXION);
    }

    private function revisarOrigen(): void
    {
        $version = (int) ($this->legado->selectOne('PRAGMA user_version')->user_version ?? 0);

        if ($version !== self::VERSION) {
            throw LegadoInvalido::por('version', ['version' => $version, 'esperada' => self::VERSION]);
        }

        $tablas = $this->legado->table('sqlite_master')->where('type', 'table')->pluck('name')->all();

        foreach (self::ORIGEN as $tabla) {
            if (! in_array($tabla, $tablas, true)) {
                throw LegadoInvalido::por('tabla', ['tabla' => $tabla]);
            }
        }

        $integridad = array_map(fn (stdClass $f): string => (string) current((array) $f), $this->legado->select('PRAGMA quick_check'));

        if ($integridad !== ['ok']) {
            throw LegadoInvalido::por('integridad', ['detalle' => implode('; ', array_slice($integridad, 0, 5))]);
        }

        $rotas = $this->legado->select('PRAGMA foreign_key_check');

        if ($rotas !== []) {
            throw LegadoInvalido::por('llaves', ['detalle' => implode('; ', array_map(
                fn (stdClass $f): string => "{$f->table} #{$f->rowid} → {$f->parent}",
                array_slice($rotas, 0, 5),
            ))]);
        }
    }

    private function revisarDestino(): void
    {
        $conDatos = array_values(array_filter(self::DESTINO, fn (string $t): bool => DB::table($t)->exists()));

        if ($conDatos !== []) {
            throw LegadoInvalido::por('destino', ['tablas' => implode(', ', $conDatos)]);
        }
    }

    // ── Catálogos ───────────────────────────────────────────────────────────────────────────────

    /** Por departamento y nombre (sin tildes ni mayúsculas): los IDs pueden ser otros. */
    private function emparejarMunicipios(): void
    {
        $clave = fn (string $departamento, string $nombre): string => Str::lower(Str::ascii($departamento.'|'.$nombre));
        $aqui = DB::table('municipios')->get(['id', 'departamento', 'nombre'])
            ->mapWithKeys(fn (stdClass $m): array => [$clave($m->departamento, $m->nombre) => (int) $m->id]);
        $faltan = [];

        foreach ($this->legado->table('municipios')->orderBy('id')->get() as $m) {
            $id = $aqui[$clave((string) $m->departamento, (string) $m->nombre)] ?? null;

            if ($id === null) {
                $faltan[(int) $m->id] = "{$m->nombre} ({$m->departamento})";
            } else {
                $this->municipios[(int) $m->id] = $id;
            }
        }

        if ($faltan === []) {
            return;
        }

        $usados = collect(['listas', 'usuarios', 'referidos'])
            ->flatMap(fn (string $t) => $this->legado->table($t)->whereNotNull('municipio_id')->distinct()->pluck('municipio_id'))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->all();
        $usadosQueFaltan = array_intersect_key($faltan, array_flip($usados));

        if ($usadosQueFaltan !== []) {
            throw LegadoInvalido::por('municipios', ['nombres' => implode(', ', $usadosQueFaltan)]);
        }

        $this->informe->avisar('municipios_sin_uso', ['nombres' => implode(', ', $faltan)]);
    }

    /** `listas` se reparte en puestos, barrios y responsabilidades (doc 10 §2, paso 2). */
    private function listas(): void
    {
        $puestos = [];
        $barrios = [];
        $nombresMunicipio = DB::table('municipios')->pluck('nombre', 'id');
        $responsabilidades = DB::table('responsabilidades')->get(['id', 'nombre'])
            ->mapWithKeys(fn (stdClass $r): array => [mb_strtolower((string) $r->nombre) => ['id' => (int) $r->id, 'nombre' => (string) $r->nombre]])
            ->all();

        foreach ($this->legado->table('listas')->orderBy('id')->cursor() as $l) {
            $id = (int) $l->id;
            $nombre = (string) $this->texto($l->nombre, 100, 'listas.nombre', $id);
            $activo = (bool) $l->activo;

            if ($l->tipo === 'puesto') {
                $municipio = $this->municipio($l->municipio_id);
                $clave = $municipio.'|'.mb_strtolower($nombre);
                $mesas = $l->mesas === null ? null : (int) $l->mesas;

                if ($mesas !== null && ($mesas < 1 || $mesas > 500)) {
                    $this->informe->avisar('mesas_puesto', ['nombre' => $nombre, 'mesas' => $mesas]);
                    $mesas = null;
                }

                if (isset($puestos[$clave])) {
                    $this->puestos[$id] = $puestos[$clave]['id'];
                    $puestos[$clave]['mesas'] = $mesas === null ? $puestos[$clave]['mesas'] : max($mesas, $puestos[$clave]['mesas'] ?? 0);
                    $puestos[$clave]['activo'] = $puestos[$clave]['activo'] || $activo;
                    $this->informe->avisar('puesto_unido', [
                        'nombre' => $nombre, 'con' => $puestos[$clave]['nombre'], 'municipio' => (string) ($nombresMunicipio[$municipio] ?? ''),
                    ]);
                } else {
                    $this->puestos[$id] = $id;
                    $puestos[$clave] = ['id' => $id, 'nombre' => $nombre, 'municipio_id' => $municipio, 'mesas' => $mesas, 'activo' => $activo];
                }
            } elseif ($l->tipo === 'barrio') {
                $clave = mb_strtolower($nombre);

                if (isset($barrios[$clave])) {
                    $this->barrios[$id] = $barrios[$clave]['id'];
                    $barrios[$clave]['activo'] = $barrios[$clave]['activo'] || $activo;
                    $this->informe->avisar('barrio_unido', ['nombre' => $nombre, 'con' => $barrios[$clave]['nombre']]);
                } else {
                    $this->barrios[$id] = $id;
                    // El sistema anterior no tenía barrios por municipio: van al de la campaña (RN-13).
                    $barrios[$clave] = ['id' => $id, 'nombre' => $nombre, 'municipio_id' => MunicipioPredeterminado::id(), 'activo' => $activo];
                }
            } else {
                // Las de esta instalación (sembradas) se emparejan por nombre; las demás se agregan.
                $clave = mb_strtolower($nombre);

                if (! isset($responsabilidades[$clave])) {
                    $nueva = DB::table('responsabilidades')->insertGetId(['nombre' => $nombre, 'activo' => $activo]);
                    $responsabilidades[$clave] = ['id' => (int) $nueva, 'nombre' => $nombre];
                } elseif ($responsabilidades[$clave]['nombre'] !== $nombre) {
                    $this->informe->avisar('responsabilidad_unida', ['nombre' => $nombre, 'con' => $responsabilidades[$clave]['nombre']]);
                }

                $this->responsabilidades[$id] = $responsabilidades[$clave]['id'];
            }
        }

        $this->volcar('puestos', array_values($puestos));
        $this->volcar('barrios', array_values($barrios));
    }

    // ── Personas ────────────────────────────────────────────────────────────────────────────────

    private function usuarios(): void
    {
        $filas = $this->legado->table('usuarios')->orderBy('id')->get();

        // Aquí `codigo` y `usuario` son únicos sin distinguir mayúsculas, también con tildes.
        foreach (['codigo', 'usuario'] as $campo) {
            $repetidos = $filas->groupBy(fn (stdClass $u): string => mb_strtolower((string) $u->{$campo}))
                ->filter(fn ($grupo): bool => $grupo->count() > 1)
                ->flatten()
                ->pluck($campo);

            if ($repetidos->isNotEmpty()) {
                throw LegadoInvalido::por('repetidos', ['campo' => $campo, 'valores' => $repetidos->implode(', ')]);
            }
        }

        $roles = array_column(Rol::cases(), 'value');
        $coordinadores = [];

        $this->volcar('usuarios', $filas->map(function (stdClass $u) use ($roles, &$coordinadores): array {
            $id = (int) $u->id;

            if (! in_array($u->rol, $roles, true)) {
                throw LegadoInvalido::por('valor', ['donde' => 'usuarios', 'id' => $id, 'campo' => 'rol', 'valor' => (string) $u->rol]);
            }

            if ($u->coordinador_id !== null) {
                $coordinadores[(int) $u->coordinador_id][] = $id;
            }

            return [
                'id' => $id,
                'codigo' => $this->identidad($u->codigo, 20, 'usuarios', 'codigo', $id),
                'nombre' => $this->texto($u->nombre, 100, 'usuarios.nombre', $id),
                'usuario' => $this->identidad($u->usuario, 60, 'usuarios', 'usuario', $id),
                'telefono' => $this->identidad($u->telefono, 10, 'usuarios', 'telefono', $id),
                // RF-SIS-10: el hash anterior se conserva y se rehace con Argon2id al primer ingreso.
                'password' => (string) $u->clave_hash,
                'rol' => $u->rol,
                'activo' => (bool) $u->activo,
                'cambiar_clave' => (bool) $u->cambiar_clave,
                'creado_en' => $this->fecha($u->creado_en, 'usuarios', 'creado_en', $id),
                'ultimo_acceso' => $this->fecha($u->ultimo_acceso, 'usuarios', 'ultimo_acceso', $id),
                'cedula' => $this->identidad($u->cedula, 11, 'usuarios', 'cedula', $id),
                'municipio_id' => $this->municipio($u->municipio_id),
                'puesto_id' => $this->lista($this->puestos, $u->puesto_id, 'usuarios', 'puesto_id', $id),
                'puesto_texto' => $this->texto($u->puesto_texto, 120, 'usuarios.puesto_texto', $id),
                'mesa' => $this->mesa($u->mesa, 'usuarios.mesa', $id),
                'barrio_id' => $this->lista($this->barrios, $u->barrio_id, 'usuarios', 'barrio_id', $id),
                'foto' => $this->fotoLider($u->foto, $id),
                'autorizacion_datos' => (bool) $u->autorizacion_datos,
                'ficha_actualizada' => $this->fecha($u->ficha_actualizada, 'usuarios', 'ficha_actualizada', $id),
            ];
        }));

        foreach ($coordinadores as $coordinador => $ids) {
            DB::table('usuarios')->whereIn('id', $ids)->update(['coordinador_id' => $coordinador]);
        }
    }

    private function referidos(): void
    {
        $this->volcar('referidos', $this->legado->table('referidos')->orderBy('id')->cursor()->map(function (stdClass $r): array {
            $id = (int) $r->id;

            if (! in_array($r->estado, ['activo', 'descartado'], true)) {
                throw LegadoInvalido::por('valor', ['donde' => 'referidos', 'id' => $id, 'campo' => 'estado', 'valor' => (string) $r->estado]);
            }

            return [
                'id' => $id,
                'nombre_completo' => $this->texto($r->nombre_completo, 120, 'referidos.nombre_completo', $id),
                'cedula' => $this->identidad($r->cedula, 11, 'referidos', 'cedula', $id),
                'telefono' => $this->identidad($r->telefono, 10, 'referidos', 'telefono', $id),
                'municipio_id' => $this->municipio($r->municipio_id),
                'puesto_id' => $this->lista($this->puestos, $r->puesto_id, 'referidos', 'puesto_id', $id),
                'puesto_texto' => $this->texto($r->puesto_texto, 120, 'referidos.puesto_texto', $id),
                'mesa' => $this->mesa($r->mesa, 'referidos.mesa', $id),
                'barrio_id' => $this->lista($this->barrios, $r->barrio_id, 'referidos', 'barrio_id', $id),
                'lider_id' => (int) $r->lider_id,
                'registrado_por' => (int) $r->registrado_por,
                'autorizacion_datos' => (bool) $r->autorizacion_datos,
                'estado' => $r->estado,
                'motivo_descarte' => $this->texto($r->motivo_descarte, 200, 'referidos.motivo_descarte', $id),
                'creado_en' => $this->fecha($r->creado_en, 'referidos', 'creado_en', $id),
                'actualizado_en' => $this->fecha($r->actualizado_en, 'referidos', 'actualizado_en', $id),
                'actualizado_por' => $r->actualizado_por === null ? null : (int) $r->actualizado_por,
            ];
        }));
    }

    private function testigos(): void
    {
        $this->volcar('testigos', $this->legado->table('testigos')->orderBy('id')->cursor()->map(function (stdClass $t): array {
            $id = (int) $t->id;

            try {
                $mesas = MesasParser::leer((string) $t->mesas, null);
            } catch (MesasInvalidas) {
                throw LegadoInvalido::por('mesas', ['id' => $id, 'valor' => (string) $t->mesas]);
            }

            return [
                'id' => $id,
                'nombre_completo' => $this->texto($t->nombre_completo, 120, 'testigos.nombre_completo', $id),
                'cedula' => $this->identidad($t->cedula, 11, 'testigos', 'cedula', $id),
                'telefono' => $this->identidad($t->telefono, 10, 'testigos', 'telefono', $id),
                'correo' => $this->texto($t->correo, 120, 'testigos.correo', $id),
                'puesto_id' => $this->lista($this->puestos, $t->puesto_id, 'testigos', 'puesto_id', $id),
                'mesas' => $mesas === [] ? null : json_encode($mesas),
                'responsabilidad_id' => $this->lista($this->responsabilidades, $t->responsabilidad_id, 'testigos', 'responsabilidad_id', $id),
                'observaciones' => $this->texto($t->observaciones, 300, 'testigos.observaciones', $id),
                'registrado_por' => (int) $t->registrado_por,
                'activo' => (bool) $t->activo,
                'usuario_id' => $t->usuario_id === null ? null : (int) $t->usuario_id,
                'creado_en' => $this->fecha($t->creado_en, 'testigos', 'creado_en', $id),
                'actualizado_en' => $this->fecha($t->actualizado_en, 'testigos', 'actualizado_en', $id),
                'actualizado_por' => $t->actualizado_por === null ? null : (int) $t->actualizado_por,
            ];
        }));
    }

    // ── Día E ───────────────────────────────────────────────────────────────────────────────────

    private function candidatos(): void
    {
        $quedan = [];

        foreach ($this->legado->table('candidatos')->orderBy('id')->get() as $c) {
            $id = (int) $c->id;
            $nombre = (string) $this->texto($c->nombre, 100, 'candidatos.nombre', $id);
            $clave = mb_strtolower($nombre);

            if (isset($quedan[$clave])) {
                $this->candidatos[$id] = $quedan[$clave]['id'];
                $quedan[$clave]['activo'] = $quedan[$clave]['activo'] || (bool) $c->activo;
                $this->informe->avisar('candidato_unido', ['nombre' => $nombre, 'con' => $quedan[$clave]['nombre']]);
            } else {
                $this->candidatos[$id] = $id;
                $quedan[$clave] = ['id' => $id, 'nombre' => $nombre, 'orden' => (int) $c->orden, 'activo' => (bool) $c->activo];
            }
        }

        $this->volcar('candidatos', array_values($quedan));
    }

    private function reportes(): void
    {
        /** @var array<string, array<string, mixed>> $quedan testigo|puesto|mesa → fila */
        $quedan = [];

        foreach ($this->legado->table('reportes_mesa')->orderBy('id')->get() as $r) {
            $id = (int) $r->id;
            $fila = [
                'id' => $id,
                'testigo_id' => (int) $r->testigo_id,
                'puesto_id' => $this->lista($this->puestos, $r->puesto_id, 'reportes_mesa', 'puesto_id', $id),
                'mesa' => (int) $r->mesa,
                'sufragantes' => $r->sufragantes === null ? null : (int) $r->sufragantes,
                'votos_urna' => (int) $r->votos_urna,
                'blanco' => (int) $r->blanco,
                'nulos' => (int) $r->nulos,
                'no_marcados' => (int) $r->no_marcados,
                'observaciones' => $this->texto($r->observaciones, 500, 'reportes_mesa.observaciones', $id),
                'foto' => $this->fotoE14((string) $r->foto, $id),
                'cliente_id' => $this->identidad($r->cliente_id, 64, 'reportes_mesa', 'cliente_id', $id),
                'enviado_por' => (int) $r->enviado_por,
                'creado_en' => $this->fecha($r->creado_en, 'reportes_mesa', 'creado_en', $id, milisegundos: true),
                'actualizado_en' => $this->fecha($r->actualizado_en, 'reportes_mesa', 'actualizado_en', $id, milisegundos: true),
            ];
            $clave = "{$fila['testigo_id']}|{$fila['puesto_id']}|{$fila['mesa']}";

            if (! isset($quedan[$clave])) {
                $quedan[$clave] = $fila;

                continue;
            }

            // Dos puestos unidos: el mismo testigo reportó la misma mesa en ambos. Queda el más reciente.
            $otro = $quedan[$clave];
            $reciente = [$fila['actualizado_en'] ?? $fila['creado_en'], $id] > [$otro['actualizado_en'] ?? $otro['creado_en'], $otro['id']];
            [$queda, $sale] = $reciente ? [$fila, $otro] : [$otro, $fila];
            $quedan[$clave] = $queda;
            $this->reportesDescartados[(int) $sale['id']] = true;

            if ($sale['foto'] !== $queda['foto']) {
                unset($this->fotos[(string) $sale['foto']]);
            }

            $this->informe->avisar('reporte_descartado', [
                'testigo' => $fila['testigo_id'], 'mesa' => $fila['mesa'], 'queda' => (int) $queda['id'], 'descartado' => (int) $sale['id'],
            ]);
        }

        $this->volcar('reportes_mesa', collect($quedan)->sortBy('id')->values()->all());

        /** @var array<string, array{reporte_id: int, candidato_id: int, votos: int}> $votos */
        $votos = [];

        foreach ($this->legado->table('reporte_votos')->orderBy('reporte_id')->orderBy('candidato_id')->cursor() as $v) {
            if (isset($this->reportesDescartados[(int) $v->reporte_id])) {
                continue;
            }

            $candidato = $this->candidatos[(int) $v->candidato_id];
            $clave = $v->reporte_id.'|'.$candidato;
            $votos[$clave] ??= ['reporte_id' => (int) $v->reporte_id, 'candidato_id' => $candidato, 'votos' => 0];
            $votos[$clave]['votos'] += (int) $v->votos;
        }

        $this->volcar('reporte_votos', array_values($votos));
    }

    // ── Consultas ───────────────────────────────────────────────────────────────────────────────

    private function consultas(): void
    {
        $this->volcar('consultas', $this->legado->table('consultas')->orderBy('id')->get()->map(function (stdClass $c): array {
            $id = (int) $c->id;

            if (! in_array($c->estado, ['abierta', 'cerrada'], true)) {
                throw LegadoInvalido::por('valor', ['donde' => 'consultas', 'id' => $id, 'campo' => 'estado', 'valor' => (string) $c->estado]);
            }

            return [
                'id' => $id,
                'nombre' => $this->texto($c->nombre, 80, 'consultas.nombre', $id),
                'estado' => $c->estado,
                'creada_por' => (int) $c->creada_por,
                'creada_en' => $this->fecha($c->creada_en, 'consultas', 'creada_en', $id),
                'cerrada_en' => $this->fecha($c->cerrada_en, 'consultas', 'cerrada_en', $id),
            ];
        }));

        foreach ($this->legado->table('consultas')->orderBy('id')->get() as $c) {
            $id = (int) $c->id;
            $this->crearPreguntas(
                $id,
                array_values(array_filter((array) json_decode($this->listaJson($c->candidatos, 'candidatos', $id), true), is_string(...))),
                array_values(array_filter((array) json_decode($this->listaJson($c->problemas, 'problemas', $id), true), is_string(...))),
                $this->texto($c->candidato_propio, 60, 'consultas.candidato_propio', $id),
            );
        }

        /** @var array<string, array{consulta_id: int, encuestador_id: int, barrio_id: int, meta: int}> $asignaciones */
        $asignaciones = [];
        $nombres = DB::table('barrios')->pluck('nombre', 'id');

        foreach ($this->legado->table('consulta_asignaciones')->orderBy('consulta_id')->orderBy('encuestador_id')->orderBy('barrio_id')->get() as $a) {
            $barrio = (int) $this->lista($this->barrios, $a->barrio_id, 'consulta_asignaciones', 'barrio_id', (int) $a->consulta_id);
            $clave = "{$a->consulta_id}|{$a->encuestador_id}|{$barrio}";

            if (isset($asignaciones[$clave])) {
                $asignaciones[$clave]['meta'] += (int) $a->meta;
                $this->informe->avisar('metas_sumadas', [
                    'encuestador' => (int) $a->encuestador_id, 'barrio' => (string) ($nombres[$barrio] ?? ''), 'consulta' => (int) $a->consulta_id,
                ]);
            } else {
                $asignaciones[$clave] = ['consulta_id' => (int) $a->consulta_id, 'encuestador_id' => (int) $a->encuestador_id, 'barrio_id' => $barrio, 'meta' => (int) $a->meta];
            }
        }

        foreach ($asignaciones as $clave => $a) {
            if ($a['meta'] > 5000 || $a['meta'] < 0) {
                $this->informe->avisar('meta_maxima', ['encuestador' => $a['encuestador_id'], 'consulta' => $a['consulta_id']]);
                $asignaciones[$clave]['meta'] = max(0, min(5000, $a['meta']));
            }
        }

        $this->volcar('consulta_asignaciones', array_values($asignaciones));

        $valores = [];

        $this->volcar('consulta_respuestas', $this->legado->table('consulta_respuestas')->orderBy('id')->cursor()->map(function (stdClass $r) use (&$valores): array {
            $id = (int) $r->id;
            $anulada = (bool) $r->anulada;
            $motivo = $this->texto($r->motivo_anulacion, 200, 'consulta_respuestas.motivo_anulacion', $id);

            if ($anulada && ($motivo === null || trim($motivo) === '')) {
                $this->informe->avisarFila(__('legado.aviso.sin_motivo'), $id);
                $motivo = __('legado.sin_motivo');
            }

            return [
                'id' => $id,
                'consulta_id' => (int) $r->consulta_id,
                'encuestador_id' => (int) $r->encuestador_id,
                'barrio_id' => $this->lista($this->barrios, $r->barrio_id, 'consulta_respuestas', 'barrio_id', $id),
                'firma' => $this->valoresDe($id, (int) $r->consulta_id, [
                    'intencion' => $this->texto($r->intencion, 60, 'consulta_respuestas.intencion', $id),
                    'segunda' => $this->texto($r->segunda, 60, 'consulta_respuestas.segunda', $id),
                    'decision' => (string) $r->decision,
                    'problema' => $this->texto($r->problema, 60, 'consulta_respuestas.problema', $id),
                    'edad' => (string) $r->edad,
                ], $valores),
                'cliente_id' => $this->identidad($r->cliente_id, 64, 'consulta_respuestas', 'cliente_id', $id),
                'capturada_en' => $this->fecha($r->capturada_en, 'consulta_respuestas', 'capturada_en', $id),
                'recibida_en' => $this->fecha($r->recibida_en, 'consulta_respuestas', 'recibida_en', $id),
                'anulada' => $anulada,
                'motivo_anulacion' => $motivo,
                'anulada_por' => $r->anulada_por === null ? null : (int) $r->anulada_por,
            ];
        }));

        foreach (array_chunk($valores, 2000) as $lote) {
            DB::table('consulta_respuesta_valores')->insert($lote);
        }
    }

    /**
     * Las 5 preguntas fijas de una consulta del sistema anterior (RF-CON-01): con su clave y lo que
     * ofrecía cada una. Las opciones con respuestas que no estén en la lista se agregan al leerlas.
     *
     * @param  list<string>  $candidatos
     * @param  list<string>  $problemas
     */
    private function crearPreguntas(int $consulta, array $candidatos, array $problemas, ?string $propio): void
    {
        $noSabe = fn (string $opcion): bool => preg_replace('/\s*\/\s*/', '/', mb_strtolower(trim($opcion))) === 'no sabe/no responde';
        $plantilla = (array) __('consultas.plantilla');
        $preguntas = [
            ['intencion', $plantilla['intencion'], $candidatos],
            ['segunda', $plantilla['segunda'], [...array_values(array_filter($candidatos, fn (string $c): bool => ! $noSabe($c))), $plantilla['ninguna']]],
            ['decision', $plantilla['decision'], $plantilla['decisiones']],
            ['problema', $plantilla['problema'], $problemas],
            ['edad', $plantilla['edad'], $plantilla['edades']],
        ];

        foreach ($preguntas as $orden => [$clave, $texto, $opciones]) {
            $pregunta = DB::table('consulta_preguntas')->insertGetId([
                'consulta_id' => $consulta, 'orden' => $orden, 'texto' => $texto, 'principal' => $clave === 'intencion', 'clave' => $clave,
            ]);
            $this->preguntas[$consulta][$clave] = ['id' => $pregunta, 'opciones' => []];

            foreach (array_values(array_unique($opciones)) as $opcion) {
                $this->opcionId($consulta, $clave, $opcion, $clave === 'intencion' && $opcion === $propio);
            }
        }
    }

    /** El id de una opción de la pregunta; si no está en su lista, la agrega para no perder la respuesta. */
    private function opcionId(int $consulta, string $clave, string $texto, bool $deLaCampana = false): int
    {
        $pregunta = $this->preguntas[$consulta][$clave];

        if (! isset($pregunta['opciones'][$texto])) {
            $this->preguntas[$consulta][$clave]['opciones'][$texto] = DB::table('consulta_opciones')->insertGetId([
                'pregunta_id' => $pregunta['id'], 'orden' => count($pregunta['opciones']), 'texto' => $texto, 'de_la_campana' => $deLaCampana,
            ]);
        }

        return $this->preguntas[$consulta][$clave]['opciones'][$texto];
    }

    /**
     * Agrega los valores de una respuesta y devuelve su firma (RF-CON-07).
     *
     * @param  array<string, string|null>  $respuestas
     * @param  list<array{respuesta_id: int, pregunta_id: int, opcion_id: int}>  $valores
     */
    private function valoresDe(int $respuesta, int $consulta, array $respuestas, array &$valores): string
    {
        $suyos = [];

        foreach ($respuestas as $clave => $texto) {
            $opcion = $this->opcionId($consulta, $clave, (string) $texto);
            $pregunta = $this->preguntas[$consulta][$clave]['id'];
            $suyos[$pregunta] = $opcion;
            $valores[] = ['respuesta_id' => $respuesta, 'pregunta_id' => $pregunta, 'opcion_id' => $opcion];
        }

        return PreguntasConsulta::firma($suyos);
    }

    private function auditoria(): void
    {
        $this->volcar('auditoria', $this->legado->table('auditoria')->orderBy('id')->cursor()->map(fn (stdClass $a): array => [
            'id' => (int) $a->id,
            'fecha' => $this->fecha($a->fecha, 'auditoria', 'fecha', (int) $a->id),
            'usuario_id' => $a->usuario_id === null ? null : (int) $a->usuario_id,
            'accion' => $this->texto($a->accion, 40, 'auditoria.accion', (int) $a->id),
            'detalle' => $this->texto($a->detalle, Auditoria::DETALLE_MAXIMO, 'auditoria.detalle', (int) $a->id),
            'ip' => $this->texto($a->ip, 45, 'auditoria.ip', (int) $a->id),
        ]));
    }

    // ── Cierre ──────────────────────────────────────────────────────────────────────────────────

    private function ajustarSecuencias(): void
    {
        foreach (self::SECUENCIAS as $tabla) {
            DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), GREATEST(COALESCE(MAX(id), 0), 1), COALESCE(MAX(id), 0) > 0) FROM {$tabla}");
        }
    }

    /**
     * Estadísticas al día para el planificador desde la primera consulta, sin esperar a autovacuum.
     * Lo importado ya está guardado: un fallo aquí se registra y no cambia el resultado.
     */
    private function analizar(): void
    {
        foreach ([...self::SECUENCIAS, 'reporte_votos', 'consulta_asignaciones'] as $tabla) {
            try {
                DB::statement("ANALYZE {$tabla}");
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    private function contar(): void
    {
        $listas = $this->legado->table('listas')->selectRaw('tipo, count(*) as n')->groupBy('tipo')->pluck('n', 'tipo');
        $anterior = [
            'puestos' => (int) ($listas['puesto'] ?? 0),
            'barrios' => (int) ($listas['barrio'] ?? 0),
            'responsabilidades' => (int) ($listas['responsabilidad'] ?? 0),
        ];

        foreach (['usuarios', 'referidos', 'testigos', 'candidatos', 'reportes_mesa', 'reporte_votos', 'consultas', 'consulta_asignaciones', 'consulta_respuestas', 'auditoria'] as $tabla) {
            $anterior[$tabla] = $this->legado->table($tabla)->count();
        }

        foreach ($anterior as $tabla => $n) {
            $this->informe->conteos[$tabla] = [$n, DB::table($tabla)->count()];
        }
    }

    /** RF-INF-02 sobre los registros activos: deben ser iguales antes y después. */
    private function compararCifras(): void
    {
        // Allá la mesa vacía podía ser '' o espacios; aquí es NULL (doc 10 §2).
        $antes = $this->cifras($this->legado, "sum(case when trim(coalesce(mesa, '')) = '' then 1 else 0 end) as sin_mesa");
        $despues = $this->cifras(DB::connection(), 'sum(case when mesa is null then 1 else 0 end) as sin_mesa');

        foreach ($antes as $cifra => $n) {
            $this->informe->cifras[$cifra] = [$n, $despues[$cifra]];
        }

        if (! $this->informe->cifrasCoinciden()) {
            throw LegadoInvalido::por('cifras', ['detalle' => collect($this->informe->cifras)
                ->map(fn (array $par, string $cifra): string => "{$cifra}: {$par[0]} → {$par[1]}")->implode(', ')]);
        }
    }

    /**
     * @param  literal-string  $sinMesa
     * @return array{registros: int, personas: int, personas_duplicadas: int, sin_mesa: int}
     */
    private function cifras(Connection $conexion, string $sinMesa): array
    {
        $activos = $conexion->table('referidos')->where('estado', 'activo');
        $fila = $activos->clone()->selectRaw('count(*) as registros, count(distinct cedula) as personas')->selectRaw($sinMesa)->first();
        $duplicadas = $conexion->query()->fromSub($activos->clone()->select('cedula')->groupBy('cedula')->havingRaw('count(*) > 1'), 'd')->count();

        return [
            'registros' => (int) ($fila->registros ?? 0),
            'personas' => (int) ($fila->personas ?? 0),
            'personas_duplicadas' => $duplicadas,
            'sin_mesa' => (int) ($fila->sin_mesa ?? 0),
        ];
    }

    private function copiarFotos(): void
    {
        foreach ($this->fotos as $destino => $origen) {
            $flujo = fopen($origen, 'rb');

            if ($flujo === false || ! Storage::disk('local')->writeStream($destino, $flujo, ['visibility' => 'private'])) {
                throw LegadoInvalido::por('copia', ['ruta' => $origen]);
            }

            if (is_resource($flujo)) {
                fclose($flujo);
            }

            $this->copiadas[] = $destino;
            $this->informe->fotosCopiadas++;
        }
    }

    // ── Valores ─────────────────────────────────────────────────────────────────────────────────

    /**
     * Inserta en lotes, en el orden recibido.
     *
     * @param  iterable<array<string, mixed>>  $filas
     */
    private function volcar(string $tabla, iterable $filas): void
    {
        $lote = [];

        foreach ($filas as $fila) {
            $lote[] = $fila;

            if (count($lote) === self::LOTE) {
                DB::table($tabla)->insert($lote);
                $lote = [];
            }
        }

        if ($lote !== []) {
            DB::table($tabla)->insert($lote);
        }
    }

    /** Texto libre: sin caracteres nulos y recortado al máximo de aquí (con aviso). */
    private function texto(mixed $valor, int $maximo, string $campo, int $id): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = (string) $valor;

        if (str_contains($texto, "\0")) {
            $texto = str_replace("\0", '', $texto);
            $this->informe->avisarFila(__('legado.aviso.nulo', ['campo' => $campo]), $id);
        }

        if (mb_strlen($texto) > $maximo) {
            $texto = mb_substr($texto, 0, $maximo);
            $this->informe->avisarFila(__('legado.aviso.recortado', ['campo' => $campo, 'maximo' => $maximo]), $id);
        }

        return $texto;
    }

    /** Dato que identifica a alguien: si no cabe, se detiene (recortarlo podría juntar dos personas). */
    private function identidad(mixed $valor, int $maximo, string $donde, string $campo, int $id): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = str_replace("\0", '', (string) $valor);

        if (mb_strlen($texto) > $maximo) {
            throw LegadoInvalido::por('largo', ['donde' => $donde, 'id' => $id, 'campo' => $campo, 'largo' => mb_strlen($texto), 'maximo' => $maximo]);
        }

        return $texto;
    }

    /** Mesa vacía (o solo espacios) ⇒ sin mesa (check `referidos_mesa_no_vacia`). */
    private function mesa(mixed $valor, string $campo, int $id): ?string
    {
        $mesa = $this->texto($valor, 10, $campo, $id);

        if ($mesa !== null && trim($mesa) === '') {
            $this->informe->avisarFila(__('legado.aviso.mesa_vacia', ['campo' => $campo]), $id);

            return null;
        }

        return $mesa;
    }

    /** Fecha UTC del sistema anterior (`2026-05-01 14:03:22[.123]`) como `timestamptz`. */
    private function fecha(mixed $valor, string $donde, string $campo, int $id, bool $milisegundos = false): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (! preg_match('/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(\.\d{1,6})?(Z|[+-]00:?00)?$/', (string) $valor, $m)) {
            throw LegadoInvalido::por('fecha', ['donde' => $donde, 'id' => $id, 'campo' => $campo, 'valor' => (string) $valor]);
        }

        // Las columnas sin fracción la cortan (como la app), en vez de dejar que PostgreSQL redondee.
        $fraccion = $milisegundos && ($m[3] ?? '') !== '' ? substr($m[3].'000', 0, 4) : '';

        return "{$m[1]} {$m[2]}{$fraccion}+00";
    }

    private function municipio(mixed $valor): ?int
    {
        return $valor === null ? null : $this->municipios[(int) $valor];
    }

    /** @param  array<int, int>  $equivalencias */
    private function lista(array $equivalencias, mixed $valor, string $donde, string $campo, int $id): ?int
    {
        if ($valor === null) {
            return null;
        }

        return $equivalencias[(int) $valor]
            ?? throw LegadoInvalido::por('lista', ['donde' => $donde, 'id' => $id, 'campo' => $campo, 'lista' => (int) $valor]);
    }

    private function listaJson(mixed $valor, string $campo, int $id): string
    {
        $lista = json_decode((string) $valor, true);

        if (! is_array($lista) || ! array_is_list($lista) || array_filter($lista, fn (mixed $x): bool => ! is_string($x)) !== []) {
            throw LegadoInvalido::por('json', ['id' => $id, 'campo' => $campo]);
        }

        return (string) json_encode($lista, JSON_UNESCAPED_UNICODE);
    }

    /** Foto de la ficha: si falta o no es una imagen, la ficha queda sin foto (con aviso). */
    private function fotoLider(mixed $valor, int $id): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        $origen = $this->archivoDeFoto((string) $valor, 'lideres', 'usuarios', $id);

        if ($origen === null) {
            return null;
        }

        $destino = 'fotos/'.$valor;
        $this->fotos[$destino] = $origen;

        return $destino;
    }

    /** Foto del E-14 (obligatoria): si falta, el reporte la conserva y queda en el informe. */
    private function fotoE14(string $valor, int $id): string
    {
        $origen = $this->archivoDeFoto($valor, 'e14', 'reportes_mesa', $id);

        if ($origen !== null) {
            $this->fotos[$valor] = $origen;
        }

        return $valor;
    }

    /** Archivo de una foto dentro de la carpeta del sistema anterior, o null si falta o no es una imagen. */
    private function archivoDeFoto(string $ruta, string $carpeta, string $donde, int $id): ?string
    {
        if (! preg_match(self::FOTO, $ruta, $m) || $m[1] !== $carpeta) {
            throw LegadoInvalido::por('foto', ['valor' => $ruta, 'donde' => $donde, 'id' => $id]);
        }

        $this->informe->fotos++;
        $archivo = $this->archivos.'/'.$ruta;

        // Dentro de su carpeta (sin enlaces que apunten a otra parte, tampoco en las carpetas).
        $real = realpath($archivo);

        if ($real === false || ! is_file($real) || is_link($archivo) || ! str_starts_with($real, $this->archivos.'/'.$carpeta.'/')) {
            $this->informe->avisarFila(__('legado.aviso.foto_falta', ['donde' => $donde]), $ruta);

            return null;
        }

        $inicio = (string) file_get_contents($real, false, null, 0, 12);
        $tipo = match (true) {
            str_starts_with($inicio, "\xFF\xD8\xFF") => 'jpg',
            str_starts_with($inicio, "\x89PNG\r\n\x1a\n") => 'png',
            str_starts_with($inicio, 'RIFF') && substr($inicio, 8, 4) === 'WEBP' => 'webp',
            default => null,
        };

        if ($tipo !== $m[2]) {
            $this->informe->avisarFila(__('legado.aviso.foto_no_imagen', ['donde' => $donde]), $ruta);

            return null;
        }

        return $real;
    }
}

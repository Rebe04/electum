<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Almacen\AnularMovimiento;
use App\Actions\Almacen\BuscarPersona;
use App\Actions\Almacen\RegistrarMovimiento;
use App\Enums\EstadoEvento;
use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Enums\TipoEvento;
use App\Enums\TipoMovimiento;
use App\Models\AgendaEvento;
use App\Models\Barrio;
use App\Models\Candidato;
use App\Models\Insumo;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Responsabilidad;
use App\Models\Testigo;
use App\Models\Usuario;
use App\Support\FechaLocal;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Datos de prueba para desarrollo: puestos y barrios/veredas, coordinadores, líderes, ~190 registros
 * (duplicados entre líderes, descartes, sin mesa, registrados por otro usuario), testigos y candidatos.
 *
 * Se suma a lo que haya: no toca usuarios existentes y no repite nada si se corre otra vez. Los
 * registros, testigos y candidatos solo se cargan si su tabla está vacía.
 *
 * Uso: php artisan db:seed --class=DemoSeeder   (cuentas nuevas con la clave Demo12345)
 */
class DemoSeeder extends Seeder
{
    public const CLAVE = 'Demo12345';

    private const PUESTOS = [
        'I.E. Colegio Central' => 12,
        'Escuela La Esperanza' => 8,
        'Coliseo Municipal' => 15,
        'Colegio Agustín Codazzi' => 10,
        'Escuela Rural El Merey' => 3,
    ];

    private const BARRIOS = [
        'Centro', 'El Bosque', 'La Esperanza', 'Villa Olímpica', 'Las Palmas', 'San Fernando',
        'Vereda La Castañeda', 'Vereda El Merey', 'Vereda Alto Iracá',
    ];

    /** Código => [nombre, coordinador, registros, activo]. */
    private const LIDERES = [
        'L-001' => ['Luis Gómez', 'C-001', 40, true],
        'L-002' => ['Ana Torres', 'C-001', 30, true],
        'L-003' => ['Pedro Rincón', 'C-001', 25, true],
        'L-004' => ['Marta Vargas', 'C-002', 35, true],
        'L-005' => ['Andrés Castro', 'C-002', 20, true],
        'L-006' => ['Sofía Herrera', null, 15, true],
        'L-007' => ['Camilo Rojas', 'C-002', 10, false],
    ];

    private const MOTIVOS = [
        'No vive en el municipio', 'Datos incorrectos', 'Ya no apoya la campaña', 'Persona fallecida',
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder no se ejecuta en producción.');
        }

        $this->call(DatabaseSeeder::class);
        fake()->seed(2026);

        $municipio = MunicipioPredeterminado::id();
        $puestos = $this->listas($municipio);
        $barrios = Barrio::query()->where('activo', true)->get();

        $admin = Usuario::query()->where('rol', Rol::Admin)->where('soporte', false)->where('activo', true)->orderBy('id')->first()
            ?? $this->cuenta(Rol::Admin, 'A-001', 'Administrador', usuario: 'admin');
        $coordinadores = collect(['C-001' => 'Carolina Ruiz', 'C-002' => 'Jorge Pardo', 'C-003' => 'Diana Mora'])
            ->map(fn (string $nombre, string $codigo) => $this->cuenta(Rol::Coordinador, $codigo, $nombre));
        $lideres = collect(self::LIDERES)->map(fn (array $datos, string $codigo) => $this->cuenta(
            Rol::Lider, $codigo, $datos[0], $datos[1] === null ? null : $coordinadores[$datos[1]], $datos[3],
        ));

        if (Referido::query()->exists()) {
            $this->command->warn('Ya hay registros: no se cargan registros de prueba.');
        } else {
            $this->registros($municipio, $puestos, $barrios, $admin, $coordinadores, $lideres);
        }

        if (! Testigo::query()->exists()) {
            $responsabilidad = Responsabilidad::query()->where('nombre', 'Testigo de mesa')->value('id');

            foreach ([['C-001', 0, [1, 2, 3]], ['C-001', 1, [1, 2, 3, 4]], ['C-002', 2, [5, 6]], [null, 2, [7]]] as [$coordinador, $puesto, $mesas]) {
                Testigo::factory()->registradoPor($coordinador === null ? $admin : $coordinadores[$coordinador])->conMesas($mesas)->create([
                    'puesto_id' => $puestos[$puesto]->id, 'responsabilidad_id' => $responsabilidad,
                ]);
            }
        }

        if (! Candidato::query()->exists()) {
            foreach (['Candidato Uno', 'Candidato Dos', 'Candidato Tres'] as $orden => $nombre) {
                Candidato::query()->create(['nombre' => $nombre, 'orden' => $orden + 1]);
            }
        }

        $almacenista = $this->cuenta(Rol::Almacenista, 'ALM-001', 'Bodega Central');
        $agenda = $this->cuenta(Rol::CoordinadorAgenda, 'AG-001', 'Agenda del candidato');
        $this->cuenta(Rol::Candidato, 'CAN-001', 'Candidato (solo consulta)');

        if (! AgendaEvento::query()->exists()) {
            $this->agenda($agenda, $lideres, $coordinadores);
        }

        if (! Insumo::query()->exists()) {
            $this->almacen($almacenista);
        }

        $this->command->info('Datos de prueba listos. Usuarios nuevos: C-001…C-003, L-001…L-007 (L-007 inactivo), ALM-001, AG-001, CAN-001'
            .($admin->wasRecentlyCreated ? ' y admin' : '').'. Clave: '.self::CLAVE);
    }

    /**
     * Agenda (RF-AGE): eventos de la semana pasada (realizados, uno cancelado) y de las dos
     * siguientes, uno reprogramado, con líderes y coordinadores como responsables.
     *
     * @param  Collection<string, Usuario>  $lideres
     * @param  Collection<string, Usuario>  $coordinadores
     */
    private function agenda(Usuario $agenda, Collection $lideres, Collection $coordinadores): void
    {
        $zona = FechaLocal::zona();
        $hoy = now($zona)->startOfDay();
        $eventos = [
            [-6, '18:00', 'Reunión con la JAC de La Esperanza', TipoEvento::Reunion, 'Salón comunal La Esperanza', $lideres['L-002'], 'realizada', 45],
            [-4, '08:00', 'Recorrido barrio Villa Olímpica', TipoEvento::Recorrido, 'Parque de Villa Olímpica', $lideres['L-001'], 'realizada', 80],
            [-2, '19:00', 'Encuentro con comerciantes', TipoEvento::Reunion, 'Cámara de Comercio', $coordinadores['C-001'], 'cancelada', null],
            [1, '07:30', 'Entrevista en la emisora local', TipoEvento::Medios, 'Emisora Comunitaria', null, 'programada', null],
            [2, '18:00', 'Reunión con la JAC El Bosque', TipoEvento::Reunion, 'Salón comunal El Bosque', $lideres['L-004'], 'reprogramada', null],
            [4, '16:00', 'Foro de jóvenes', TipoEvento::EventoPublico, 'Coliseo Municipal', $coordinadores['C-002'], 'programada', null],
            [9, '10:00', 'Visita a la Alcaldía', TipoEvento::Institucional, 'Alcaldía Municipal', null, 'programada', null],
        ];

        foreach ($eventos as [$dias, $hora, $titulo, $tipo, $lugar, $responsable, $estado, $asistentes]) {
            [$h, $m] = array_map('intval', explode(':', $hora));
            $evento = AgendaEvento::query()->create([
                'titulo' => $titulo, 'tipo' => $tipo, 'lugar' => $lugar, 'responsable_id' => $responsable?->id,
                'inicio' => $hoy->addDays($dias)->setTime($h, $m)->utc(), 'asistentes_estimados' => 50, 'creado_por' => $agenda->id,
            ]);
            $evento->forceFill(match ($estado) {
                'realizada' => ['estado' => EstadoEvento::Realizada, 'asistentes_reales' => $asistentes],
                'cancelada' => ['estado' => EstadoEvento::Cancelada, 'motivo_cancelacion' => 'Lluvia fuerte'],
                'reprogramada' => ['estado' => EstadoEvento::Reprogramada, 'reprogramaciones' => 1],
                default => [],
            })->save();
        }
    }

    /**
     * Almacén (RF-ALM): cinco insumos con su entrada y entregas a referidos (con su barrio, para el
     * mapa de entregas), una devolución y una entrega anulada. Usa las acciones reales: las
     * existencias quedan bien.
     */
    private function almacen(Usuario $almacenista): void
    {
        $registrar = app(RegistrarMovimiento::class);
        // Nombre => [cantidad que entra, mínimo de alerta].
        $catalogo = ['Afiches' => [500, 100], 'Pendones' => [40, 10], 'Gorras' => [120, 30], 'Camisetas' => [60, 20], 'Volantes' => [2000, 300]];
        $insumos = collect($catalogo)->map(fn (array $datos, string $nombre) => Insumo::query()->create(['nombre' => $nombre, 'minimo_alerta' => $datos[1]]));

        $registrar->handle($almacenista, TipoMovimiento::Entrada, [
            'fecha' => now(FechaLocal::zona())->subDays(20)->toDateString(), 'acta' => 'ACT-001', 'nota' => 'Compra inicial',
            'lineas' => array_values($insumos->map(fn (Insumo $i, string $nombre) => ['insumo_id' => $i->id, 'cantidad' => $catalogo[$nombre][0]])->all()),
        ], null);

        $buscar = app(BuscarPersona::class);
        $personas = Referido::query()->activos()->inRandomOrder()->limit(15)->pluck('cedula');
        $entregas = [];

        foreach ($personas as $i => $cedula) {
            $persona = $buscar->handle((string) $cedula);

            if ($persona === null) {
                continue;
            }

            $entregas[] = $registrar->handle($almacenista, TipoMovimiento::Entrega, [
                'fecha' => now(FechaLocal::zona())->subDays(15 - $i)->toDateString(), 'acta' => null, 'nota' => null,
                'lineas' => [
                    ['insumo_id' => $insumos['Afiches']->id, 'cantidad' => fake()->numberBetween(10, 30)],
                    ['insumo_id' => $insumos['Volantes']->id, 'cantidad' => fake()->numberBetween(50, 120)],
                    ...($i % 3 === 0 ? [['insumo_id' => $insumos['Gorras']->id, 'cantidad' => fake()->numberBetween(5, 10)]] : []),
                ],
            ], $persona);
        }

        $ultima = end($entregas);

        if ($ultima !== false && $ultima->cedula !== null) {
            $registrar->handle($almacenista, TipoMovimiento::Devolucion, [
                'fecha' => now(FechaLocal::zona())->toDateString(), 'acta' => null, 'nota' => 'Sobraron',
                'lineas' => [['insumo_id' => $insumos['Volantes']->id, 'cantidad' => 20]],
            ], $buscar->handle($ultima->cedula));
        }

        if (count($entregas) > 1) {
            app(AnularMovimiento::class)->handle($almacenista, $entregas[0], 'Prueba: entrega anulada');
        }
    }

    /**
     * Puestos del municipio de la campaña (y uno inactivo), un puesto en Granada (Meta) y los barrios/veredas
     * (y uno inactivo). Devuelve los puestos activos del municipio, en orden.
     *
     * @return list<Puesto>
     */
    private function listas(int $municipio): array
    {
        $puestos = [];

        foreach (self::PUESTOS as $nombre => $mesas) {
            $puestos[] = $this->puesto($municipio, $nombre, $mesas);
        }

        $this->puesto($municipio, 'Puesto Antiguo (cerrado)', 4, activo: false);

        $granada = Municipio::query()->where('departamento', 'Meta')->where('nombre', 'Granada')->value('id');

        if ($granada !== null) {
            $this->puesto($granada, 'I.E. Granada', 10);
        }

        foreach ([...self::BARRIOS, 'Barrio Viejo (inactivo)'] as $nombre) {
            Barrio::query()->where('municipio_id', $municipio)->whereRaw('lower(nombre) = lower(?)', [$nombre])->exists()
                || Barrio::query()->create(['nombre' => $nombre, 'municipio_id' => $municipio, 'activo' => ! str_contains($nombre, 'inactivo')]);
        }

        return $puestos;
    }

    private function puesto(int $municipio, string $nombre, int $mesas, bool $activo = true): Puesto
    {
        return Puesto::query()->where('municipio_id', $municipio)->whereRaw('lower(nombre) = lower(?)', [$nombre])->first()
            ?? Puesto::query()->create(['municipio_id' => $municipio, 'nombre' => $nombre, 'mesas' => $mesas, 'activo' => $activo]);
    }

    /** La cuenta con ese usuario si ya existe (sin tocarla); si no, una nueva con la clave de prueba. */
    private function cuenta(Rol $rol, string $codigo, string $nombre, ?Usuario $coordinador = null, bool $activo = true, ?string $usuario = null): Usuario
    {
        $usuario ??= $codigo;

        return Usuario::query()->whereRaw('lower(usuario) = lower(?)', [$usuario])->first()
            ?? Usuario::query()->create([
                'codigo' => $codigo, 'usuario' => $usuario, 'nombre' => $nombre, 'rol' => $rol, 'activo' => $activo,
                'password' => self::CLAVE, 'cambiar_clave' => false, 'coordinador_id' => $coordinador?->id,
                'telefono' => fake()->numerify('3#########'),
            ]);
    }

    /**
     * Registros de los últimos 45 días: la mayoría en el municipio de la campaña, algunos sin mesa, en
     * Granada o con el puesto escrito; algunos registrados por el administrador o el coordinador a nombre
     * del líder, y otros de los propios coordinadores. Después, descartes y la misma persona con varios líderes.
     *
     * @param  list<Puesto>  $puestos
     * @param  Collection<int, Barrio>  $barrios
     * @param  Collection<string, Usuario>  $coordinadores
     * @param  Collection<string, Usuario>  $lideres
     */
    private function registros(int $municipio, array $puestos, Collection $barrios, Usuario $admin, Collection $coordinadores, Collection $lideres): void
    {
        $granada = Puesto::query()->where('nombre', 'I.E. Granada')->first();

        $ubicacion = function () use ($municipio, $puestos, $granada): array {
            $azar = fake()->numberBetween(1, 100);

            if ($azar <= 4 && $granada !== null) {
                return ['municipio_id' => $granada->municipio_id, 'puesto_id' => $granada->id, 'puesto_texto' => null, 'mesa' => (string) fake()->numberBetween(1, 10)];
            }

            if ($azar <= 8) {
                return ['municipio_id' => $municipio, 'puesto_id' => null, 'puesto_texto' => 'Escuela vereda El Playón', 'mesa' => null];
            }

            $puesto = fake()->randomElement($puestos);

            return [
                'municipio_id' => $municipio, 'puesto_id' => $puesto->id, 'puesto_texto' => null,
                'mesa' => $azar <= 22 ? null : (string) fake()->numberBetween(1, $puesto->mesas ?? 1),
            ];
        };

        $crear = fn (Usuario $lider, Usuario $registra, array $datos = []): Referido => Referido::factory()->create([
            // Nombre y dos apellidos, sin los tratamientos que agrega fake()->name() ("Srta.", "Ing.").
            'nombre_completo' => fake()->firstName().' '.fake()->lastName().' '.fake()->lastName(),
            ...$ubicacion(),
            'barrio_id' => $barrios->random()->id,
            'lider_id' => $lider->id,
            'registrado_por' => $registra->id,
            'creado_en' => fake()->dateTimeBetween('-45 days'),
            ...$datos,
        ]);

        $todos = collect();

        foreach (self::LIDERES as $codigo => [, $coordinador, $cantidad]) {
            $lider = $lideres[$codigo];

            for ($i = 0; $i < $cantidad; $i++) {
                $registra = match (true) {
                    $i % 12 === 5 => $admin,
                    $i % 12 === 9 && $coordinador !== null => $coordinadores[$coordinador],
                    default => $lider,
                };
                $todos->push($crear($lider, $registra));
            }
        }

        foreach (['C-001' => 8, 'C-002' => 5] as $codigo => $cantidad) {
            for ($i = 0; $i < $cantidad; $i++) {
                $todos->push($crear($coordinadores[$codigo], $coordinadores[$codigo]));
            }
        }

        // Descartes (no cuentan como duplicado ni en los totales).
        foreach ($todos->random(10) as $referido) {
            $referido->update(['estado' => EstadoReferido::Descartado, 'motivo_descarte' => fake()->randomElement(self::MOTIVOS)]);
        }

        // La misma persona con otros líderes: del mismo coordinador, de otro, con un coordinador y en tres líderes.
        $persona = fn (Referido $r): array => ['nombre_completo' => $r->nombre_completo, 'cedula' => $r->cedula, 'telefono' => $r->telefono];
        $deLider = fn (string $codigo): Referido => $todos->where('lider_id', $lideres[$codigo]->id)->where('estado', EstadoReferido::Activo)->random();

        foreach ([['L-001', ['L-002']], ['L-001', ['L-004']], ['L-002', ['L-005']], ['L-003', ['L-006']],
            ['L-004', ['L-001', 'L-006']], ['L-005', ['L-003', 'L-002']], ['L-006', ['L-004']], ['L-002', ['C-002']]] as [$origen, $otros]) {
            $original = $deLider($origen);

            foreach ($otros as $otro) {
                $con = $lideres[$otro] ?? $coordinadores[$otro];
                $crear($con, $con, $persona($original));
            }
        }

        // Descartado con otro líder que lo tiene activo: sí es un cruce; del mismo líder, no.
        $original = $deLider('L-003');
        $crear($lideres['L-005'], $lideres['L-005'], [...$persona($original), 'estado' => EstadoReferido::Descartado, 'motivo_descarte' => 'Duplicado con otro líder']);
        $original = $deLider('L-004');
        $crear($lideres['L-004'], $lideres['L-004'], [...$persona($original), 'estado' => EstadoReferido::Descartado, 'motivo_descarte' => 'Datos incorrectos']);
    }
}

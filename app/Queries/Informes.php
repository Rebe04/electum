<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Enums\TipoInforme;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Colacion;
use App\Support\Excel\Columna;
use App\Support\FechaLocal;
use App\Support\FiltrosInforme;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Informes (RF-INF-02, RF-INF-03) sobre los "registros contados": activos, del alcance (RN-02) y
 * con los filtros de RF-INF-01. Las fechas se comparan en UTC con el día local de Colombia (RN-10);
 * "ahora" sale del reloj de la aplicación, no del de la base.
 */
final class Informes
{
    private const int DIAS_GRAFICA = 30;

    /**
     * El registro contado `c` (activo) es duplicado: su cédula tiene otro registro activo en la
     * campaña (RF-INF-03). PostgreSQL arma una sola vez la tabla hash de las cédulas en cruce.
     */
    private const string DUPLICADO = "c.cedula in (select cedula from referidos where estado = 'activo' group by cedula having count(*) > 1)";

    private const string PUESTO = "coalesce(p.nombre, c.puesto_texto, '')";

    private const string MUNICIPIO = "m.nombre || ' (' || m.departamento || ')'";

    /** Barrio de la lista `b` o escrito a mano (RF-REF-02), y su municipio: el del barrio o, si es escrito, el del registro. */
    private const string BARRIO = 'coalesce(b.nombre, c.barrio_texto)';

    private const string MUNICIPIO_DEL_BARRIO = 'coalesce(b.municipio_id, c.municipio_id)';

    private const string FECHA_LOCAL = "'YYYY-MM-DD HH24:MI:SS'";

    /** Paso 2 sobre self::porCedula (alias `g` o `x`): personas, registros y sin mesa del grupo. */
    private const string PERSONAS = 'count(*) as personas, sum(registros) as registros, sum(sin_mesa) as sin_mesa';

    /** @return Builder<Referido> */
    public function contados(Usuario $quien, FiltrosInforme $filtros): Builder
    {
        return Referido::query()->visiblePara($quien)->filtrar($filtros->registros());
    }

    /**
     * RF-INF-02: cifras, registros por día de los últimos 30 días locales y, para supervisores, el equipo.
     *
     * @return array{registros: int, personas: int, personas_duplicadas: int, sin_mesa: int, hoy: int, ultimos_7_dias: int, por_dia: list<array{fecha: string, registros: int}>, equipo: array{total: int, con_registros: int, activos_24h: int}|null}
     */
    public function resumen(Usuario $quien, FiltrosInforme $filtros): array
    {
        $ahora = CarbonImmutable::now();
        $hoy = $ahora->setTimezone(FechaLocal::zona())->startOfDay();
        $desde = $hoy->subDays(self::DIAS_GRAFICA - 1);

        // Por cédula primero: las personas salen de una tabla hash, sin ordenar todos los registros.
        $porCedula = $this->contados($quien, $filtros)->toBase()
            ->select('referidos.cedula')
            ->selectRaw('count(*) as registros, count(*) filter (where referidos.mesa is null) as sin_mesa')
            ->selectRaw('count(*) filter (where referidos.creado_en >= ? and referidos.creado_en < ?) as hoy', [$hoy->utc(), $hoy->addDay()->utc()])
            ->selectRaw('count(*) filter (where referidos.creado_en >= ?) as ultimos_7_dias', [$ahora->subDays(7)->utc()])
            ->groupBy('referidos.cedula');

        // El administrador sin filtros cuenta toda la campaña: una cédula está duplicada si su propio
        // grupo tiene más de un registro, sin volver a agrupar toda la tabla (Inicio con 100.000).
        $todaLaCampana = $quien->rol === Rol::Admin && array_filter($filtros->toArray(), is_int(...)) === [];
        $duplicado = $todaLaCampana ? 'c.registros > 1' : self::DUPLICADO;

        $cifras = DB::query()->fromSub($porCedula, 'c')
            ->selectRaw("count(*) as personas, count(*) filter (where {$duplicado}) as personas_duplicadas")
            ->selectRaw('sum(c.registros) as registros, sum(c.sin_mesa) as sin_mesa, sum(c.hoy) as hoy, sum(c.ultimos_7_dias) as ultimos_7_dias')
            ->first();

        /** @var array<string, int> $porDia */
        $porDia = $this->contados($quien, $filtros)->toBase()
            ->selectRaw('(referidos.creado_en at time zone ?)::date::text as dia, count(*) as registros', [FechaLocal::zona()])
            ->where('referidos.creado_en', '>=', $desde->utc())
            ->groupByRaw('1')
            ->pluck('registros', 'dia')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();

        return [
            'registros' => (int) ($cifras->registros ?? 0),
            'personas' => (int) ($cifras->personas ?? 0),
            'personas_duplicadas' => (int) ($cifras->personas_duplicadas ?? 0),
            'sin_mesa' => (int) ($cifras->sin_mesa ?? 0),
            'hoy' => (int) ($cifras->hoy ?? 0),
            'ultimos_7_dias' => (int) ($cifras->ultimos_7_dias ?? 0),
            'por_dia' => array_map(function (int $atras) use ($hoy, $porDia): array {
                $fecha = $hoy->subDays($atras)->toDateString();

                return ['fecha' => $fecha, 'registros' => $porDia[$fecha] ?? 0];
            }, range(self::DIAS_GRAFICA - 1, 0)),
            'equipo' => $quien->rol->esSupervisor() ? $this->equipo($quien, $ahora) : null,
        ];
    }

    /** RF-INF-03: un informe tabular (o la Base, que solo se exporta) con sus columnas y su orden. */
    public function tabla(TipoInforme $tipo, Usuario $quien, FiltrosInforme $filtros): TablaInforme
    {
        $contados = $this->contados($quien, $filtros)->toBase();

        $consulta = match ($tipo) {
            TipoInforme::Base => $this->base($contados),
            TipoInforme::Municipios => $this->porMunicipio($contados),
            TipoInforme::Barrios => $this->porBarrio($contados),
            TipoInforme::Puestos => $this->porPuesto($contados),
            TipoInforme::Mesas => $this->porMesa($contados),
            TipoInforme::Lideres => $this->porLider($contados, $quien, $filtros),
            TipoInforme::Coordinadores => $this->porCoordinador($contados, $filtros),
            TipoInforme::Duplicados => $this->duplicados($contados),
            TipoInforme::SinMesa => $this->sinMesa($contados),
        };

        return new TablaInforme($tipo, $this->columnas($tipo), $consulta);
    }

    /** @return array<string, Columna> */
    private function columnas(TipoInforme $tipo): array
    {
        $columnas = match ($tipo) {
            TipoInforme::Base => [
                'nombre_completo' => 32, 'cedula' => 14, 'telefono' => 14, 'departamento' => 16, 'municipio_votacion' => 22,
                'puesto' => 30, 'mesa' => 8, 'barrio' => 24, 'codigo_lider' => 12, 'lider' => 26, 'coordinador' => 30,
                'duplicado' => 11, 'fecha_registro' => 20,
            ],
            TipoInforme::Municipios => ['departamento' => 18, 'municipio' => 26, 'personas' => -12, 'registros' => -12, 'sin_mesa' => -12],
            TipoInforme::Barrios => ['barrio' => 30, 'municipio' => 26, 'personas' => -12, 'registros' => -12, 'sin_mesa' => -12],
            TipoInforme::Puestos => ['municipio' => 26, 'puesto' => 34, 'personas' => -12, 'registros' => -12, 'con_mesa' => -12, 'sin_mesa' => -12],
            TipoInforme::Mesas => ['municipio' => 26, 'puesto' => 34, 'mesa' => 10, 'personas' => -12],
            TipoInforme::Lideres => [
                'codigo' => 12, 'nombre' => 28, 'rol' => 14, 'coordinador' => 30, 'registros' => -12, 'duplicados' => -12,
                'sin_mesa' => -12, 'ultimo_registro' => 20, 'ultimo_acceso' => 20, 'estado' => 10,
            ],
            TipoInforme::Coordinadores => [
                'codigo' => 12, 'coordinador' => 28, 'lideres' => -16, 'registros' => -12, 'personas' => -12,
                'duplicados' => -12, 'sin_mesa' => -12,
            ],
            TipoInforme::Duplicados => ['cedula' => 14, 'nombre' => 30, 'veces' => -10, 'registrado_por' => 80],
            TipoInforme::SinMesa => ['nombre_completo' => 32, 'cedula' => 14, 'telefono' => 14, 'municipio' => 26, 'puesto' => 30, 'barrio' => 24, 'lider' => 30],
        };

        // Un ancho negativo marca una columna numérica.
        $resultado = [];

        foreach ($columnas as $clave => $ancho) {
            $resultado[$clave] = new Columna(__("informes.columnas.{$clave}"), abs($ancho), $ancho < 0);
        }

        return $resultado;
    }

    private function desde(QueryBuilder $contados): QueryBuilder
    {
        return DB::query()->fromSub($contados, 'c');
    }

    /** Una fila por municipio con registros; personas de mayor a menor, luego municipio y departamento. */
    private function porMunicipio(QueryBuilder $contados): QueryBuilder
    {
        return DB::query()->fromSub($this->porCedula($this->desde($contados), 'c.municipio_id', 'c.municipio_id'), 'g')
            ->join('municipios as m', 'm.id', '=', 'g.municipio_id')
            ->select('m.departamento', 'm.nombre as municipio')
            ->selectRaw(self::PERSONAS)
            ->groupBy('m.id', 'm.departamento', 'm.nombre')
            ->orderByDesc('personas')->orderByRaw(Colacion::sinMayusculas('m.nombre'))->orderByRaw(Colacion::sinMayusculas('m.departamento'))->orderBy('m.id');
    }

    /**
     * Una fila por municipio + nombre de barrio sin distinguir mayúsculas: un barrio de la lista (único
     * en su municipio) junto con los escritos a mano con su mismo nombre. Se muestra el nombre de la
     * lista o, si no hay, la escritura del registro más antiguo. Personas de mayor a menor, luego
     * barrio y municipio.
     */
    private function porBarrio(QueryBuilder $contados): QueryBuilder
    {
        $registros = $this->desde($contados)->leftJoin('barrios as b', 'b.id', '=', 'c.barrio_id');
        $grupos = DB::query()->fromSub($this->porCedula(
            $registros,
            self::MUNICIPIO_DEL_BARRIO.' as municipio_id, lower('.self::BARRIO.') as clave, max(b.nombre) as de_lista',
            self::MUNICIPIO_DEL_BARRIO.', lower('.self::BARRIO.')',
        ), 'x')
            ->select('x.municipio_id', 'x.clave')
            ->selectRaw('max(x.de_lista) as de_lista, '.self::PERSONAS)
            ->groupBy('x.municipio_id', 'x.clave');

        $escrito = '(select r.barrio_texto from referidos r where r.barrio_id is null and r.municipio_id = g.municipio_id '
            .'and lower(r.barrio_texto) = g.clave order by r.creado_en, r.id limit 1)';

        $barrio = "coalesce(g.de_lista, {$escrito})";

        return DB::query()->fromSub($grupos, 'g')
            ->join('municipios as m', 'm.id', '=', 'g.municipio_id')
            ->selectRaw("{$barrio} as barrio, ".self::MUNICIPIO.' as municipio')
            ->addSelect('g.personas', 'g.registros', 'g.sin_mesa')
            ->orderByDesc('g.personas')->orderByRaw(Colacion::sinMayusculas($barrio))->orderByRaw(Colacion::sinMayusculas('m.nombre'))->orderBy('g.municipio_id');
    }

    /**
     * Paso 1 del conteo de personas: los registros `c` agrupados por `$grupo` y cédula, con cuántos
     * registros (con y sin mesa, y duplicados) tiene cada cédula en el grupo. Cada informe agrupa
     * después por sus claves: personas = count(*) y lo demás se suma (self::PERSONAS). Contar
     * cédulas distintas así usa una tabla hash en vez de ordenar todos los registros.
     *
     * @param  QueryBuilder  $registros  self::desde() con los joins que pidan las claves
     * @param  literal-string  $seleccion  claves del grupo, con alias (p. ej. "c.municipio_id")
     * @param  literal-string  $grupo  las mismas expresiones, sin alias
     */
    private function porCedula(QueryBuilder $registros, string $seleccion, string $grupo, bool $duplicados = false): QueryBuilder
    {
        return $registros
            ->selectRaw($seleccion.', count(*) as registros, count(*) filter (where c.mesa is null) as sin_mesa')
            ->selectRaw('count(*) filter (where c.mesa is not null) as con_mesa')
            ->when($duplicados, fn (QueryBuilder $q) => $q->selectRaw('count(*) filter (where '.self::DUPLICADO.') as duplicados'))
            ->groupByRaw($grupo.', c.cedula');
    }

    /** Los registros contados `c` con su puesto de la lista `p` (para self::PUESTO). */
    private function conPuesto(QueryBuilder $contados): QueryBuilder
    {
        return $this->desde($contados)->leftJoin('puestos as p', 'p.id', '=', 'c.puesto_id');
    }

    /**
     * Una fila por municipio + nombre de puesto sin distinguir mayúsculas (de la lista o escrito), con
     * la escritura del registro más antiguo; personas de mayor a menor, luego puesto y municipio.
     */
    private function porPuesto(QueryBuilder $contados): QueryBuilder
    {
        $grupos = DB::query()->fromSub($this->porCedula($this->conPuesto($contados), 'c.municipio_id, lower('.self::PUESTO.') as clave', 'c.municipio_id, lower('.self::PUESTO.')'), 'x')
            ->select('x.municipio_id', 'x.clave')
            ->selectRaw(self::PERSONAS.', sum(x.con_mesa) as con_mesa')
            ->groupBy('x.municipio_id', 'x.clave');

        return $this->conEscritura($contados, $grupos)
            ->addSelect('g.personas', 'g.registros', 'g.con_mesa', 'g.sin_mesa')
            ->orderByDesc('g.personas')->orderByRaw(Colacion::sinMayusculas('e.puesto'))->orderByRaw(Colacion::sinMayusculas('m.nombre'))->orderBy('e.primer_id');
    }

    /**
     * Una fila por municipio + puesto (agrupado y escrito como en porPuesto) + mesa: primero las
     * mesas que empiezan por dígitos (por ese número), luego las demás (alfabético) y al final "Sin mesa".
     */
    private function porMesa(QueryBuilder $contados): QueryBuilder
    {
        $grupos = DB::query()->fromSub($this->porCedula($this->conPuesto($contados), 'c.municipio_id, lower('.self::PUESTO.') as clave, c.mesa', 'c.municipio_id, lower('.self::PUESTO.'), c.mesa'), 'x')
            ->select('x.municipio_id', 'x.clave', 'x.mesa')
            ->selectRaw('count(*) as personas')
            ->groupBy('x.municipio_id', 'x.clave', 'x.mesa');

        return $this->conEscritura($contados, $grupos)
            ->addSelect('g.personas')
            ->selectRaw('coalesce(g.mesa, ?) as mesa', [__('informes.sin_mesa')])
            ->orderByRaw(Colacion::sinMayusculas('m.nombre'))->orderByRaw(Colacion::sinMayusculas('m.departamento'))->orderByRaw(Colacion::sinMayusculas('e.puesto'))
            ->orderByRaw('g.mesa is null')
            ->orderByRaw("g.mesa !~ '^[0-9]'")
            ->orderByRaw("substring(g.mesa from '^[0-9]+')::numeric")
            ->orderByRaw(Colacion::sinMayusculas('g.mesa'));
    }

    /**
     * Los grupos `g` (municipio_id, clave) con el municipio `m` y la escritura `e` del puesto: la del
     * registro más antiguo del grupo. Se elige entre las variantes escritas, que son pocas, en vez
     * de ordenar todos los registros.
     */
    private function conEscritura(QueryBuilder $contados, QueryBuilder $grupos): QueryBuilder
    {
        $variantes = $this->conPuesto($contados)
            ->select('c.municipio_id')
            ->selectRaw(self::PUESTO.' as puesto, min(c.creado_en) as primero, min(c.id) as primer_id')
            ->groupBy('c.municipio_id')
            ->groupByRaw(self::PUESTO);

        $escrituras = DB::query()->fromSub($variantes, 'v')
            ->selectRaw('distinct on (v.municipio_id, lower(v.puesto)) v.municipio_id, lower(v.puesto) as clave, v.puesto, v.primer_id')
            ->orderByRaw('v.municipio_id, lower(v.puesto), v.primero, v.primer_id');

        return DB::query()->fromSub($grupos, 'g')
            ->joinSub($escrituras, 'e', fn (JoinClause $j) => $j->on('e.municipio_id', '=', 'g.municipio_id')->on('e.clave', '=', 'g.clave'))
            ->join('municipios as m', 'm.id', '=', 'g.municipio_id')
            ->select('e.puesto')
            ->selectRaw(self::MUNICIPIO.' as municipio');
    }

    /**
     * Líderes y coordinadores del alcance (RN-03), también inactivos y en cero, más los admins con
     * registros contados; nunca testigos, encuestadores ni el soporte. Registros de mayor a menor.
     */
    private function porLider(QueryBuilder $contados, Usuario $quien, FiltrosInforme $filtros): QueryBuilder
    {
        $zona = FechaLocal::zona();

        return Usuario::query()->visiblePara($quien)->toBase()
            ->leftJoinSub($contados, 'c', 'c.lider_id', '=', 'usuarios.id')
            ->leftJoin('usuarios as k', 'k.id', '=', 'usuarios.coordinador_id')
            ->where('usuarios.soporte', false)
            ->whereIn('usuarios.rol', [Rol::Lider->value, Rol::Coordinador->value, Rol::Admin->value])
            ->when($filtros->lider, fn (QueryBuilder $q, int $id) => $q->where('usuarios.id', $id))
            ->when($filtros->coordinador, fn (QueryBuilder $q, int $id) => $q->where(fn (QueryBuilder $equipo) => $equipo
                ->where('usuarios.id', $id)->orWhere('usuarios.coordinador_id', $id)))
            ->select('usuarios.codigo', 'usuarios.nombre')
            ->selectRaw('case usuarios.rol when ? then ? when ? then ? else ? end as rol', [
                Rol::Lider->value, Rol::Lider->etiqueta(), Rol::Coordinador->value, Rol::Coordinador->etiqueta(), Rol::Admin->etiqueta(),
            ])
            ->selectRaw("k.codigo || ' - ' || k.nombre as coordinador")
            ->selectRaw('count(c.id) as registros, count(c.id) filter (where '.self::DUPLICADO.') as duplicados')
            ->selectRaw('count(c.id) filter (where c.mesa is null) as sin_mesa')
            ->selectRaw('to_char(max(c.creado_en) at time zone ?, '.self::FECHA_LOCAL.') as ultimo_registro', [$zona])
            ->selectRaw('to_char(usuarios.ultimo_acceso at time zone ?, '.self::FECHA_LOCAL.') as ultimo_acceso', [$zona])
            ->selectRaw('case when usuarios.activo then ? else ? end as estado', [__('informes.activo'), __('informes.inactivo')])
            ->groupBy('usuarios.id', 'k.codigo', 'k.nombre')
            // Un administrador solo aparece si tiene registros contados.
            ->havingRaw('usuarios.rol <> ? or count(c.id) > 0', [Rol::Admin->value])
            ->orderByDesc('registros')->orderByRaw('lower(usuarios.codigo)')->orderBy('usuarios.id');
    }

    /**
     * Cada coordinador (también inactivo y en cero) con sus líderes activos de hoy y lo contado de
     * él y de sus líderes. Con filtro de líder, solo la fila del coordinador de ese usuario.
     */
    private function porCoordinador(QueryBuilder $contados, FiltrosInforme $filtros): QueryBuilder
    {
        $coordinadorDe = "case when l.rol = 'coordinador' then l.id else l.coordinador_id end";
        $porCoordinador = DB::query()->fromSub($this->porCedula($this->desde($contados)->join('usuarios as l', 'l.id', '=', 'c.lider_id'), $coordinadorDe.' as coordinador_id', $coordinadorDe, duplicados: true), 'x')
            ->select('x.coordinador_id')
            ->selectRaw(self::PERSONAS.', sum(x.duplicados) as duplicados')
            ->groupBy('x.coordinador_id');

        return Usuario::query()->deRol(Rol::Coordinador)->toBase()
            ->leftJoinSub($porCoordinador, 'a', 'a.coordinador_id', '=', 'usuarios.id')
            ->when($filtros->coordinador, fn (QueryBuilder $q, int $id) => $q->where('usuarios.id', $id))
            ->when($filtros->lider, fn (QueryBuilder $q, int $id) => $q->where('usuarios.id', fn (QueryBuilder $sub) => $sub
                ->from('usuarios as l')->selectRaw($coordinadorDe)->where('l.id', $id)))
            ->select('usuarios.codigo', 'usuarios.nombre as coordinador')
            ->selectRaw("(select count(*) from usuarios as li where li.coordinador_id = usuarios.id and li.activo and li.rol = 'lider') as lideres")
            ->selectRaw('coalesce(a.registros, 0) as registros, coalesce(a.personas, 0) as personas')
            ->selectRaw('coalesce(a.duplicados, 0) as duplicados, coalesce(a.sin_mesa, 0) as sin_mesa')
            ->orderByDesc('registros')->orderByRaw('lower(usuarios.codigo)')->orderBy('usuarios.id');
    }

    /**
     * Cédulas con algún registro contado y dos o más activos en toda la campaña: nombre del contado
     * más antiguo, veces y quién la registró (del más antiguo al más reciente). Veces de mayor a
     * menor, luego la cédula por su valor.
     */
    private function duplicados(QueryBuilder $contados): QueryBuilder
    {
        $enCruce = Referido::query()->activos()->toBase()->select('cedula')->groupBy('cedula')->havingRaw('count(*) > 1');
        $cedulas = $this->desde($contados)
            ->whereIn('c.cedula', $enCruce)
            ->select('c.cedula')
            ->selectRaw('(array_agg(c.nombre_completo order by c.creado_en, c.id))[1] as nombre')
            ->groupBy('c.cedula');

        return DB::query()->fromSub($cedulas, 'x')
            ->join('referidos as r', fn (JoinClause $j) => $j->on('r.cedula', '=', 'x.cedula')->where('r.estado', EstadoReferido::Activo->value))
            ->join('usuarios as l', 'l.id', '=', 'r.lider_id')
            ->leftJoin('usuarios as k', 'k.id', '=', 'l.coordinador_id')
            ->select('x.cedula', 'x.nombre')
            ->selectRaw('count(*) as veces')
            ->selectRaw("string_agg(l.codigo || ' ' || l.nombre || coalesce(' (coord. ' || k.codigo || ')', ''), ' | ' order by r.creado_en, r.id) as registrado_por")
            ->groupBy('x.cedula', 'x.nombre')
            ->orderByDesc('veces')->orderByRaw('length(x.cedula)')->orderBy('x.cedula');
    }

    /** Un registro contado sin mesa por fila, con el puesto como se guardó; por puesto y nombre. */
    private function sinMesa(QueryBuilder $contados): QueryBuilder
    {
        return $this->conLugarYLider($contados)
            ->whereNull('c.mesa')
            ->select('c.nombre_completo', 'c.cedula', 'c.telefono')
            ->selectRaw(self::BARRIO.' as barrio')
            ->selectRaw(self::MUNICIPIO.' as municipio, '.self::PUESTO.' as puesto')
            ->selectRaw("l.codigo || ' - ' || l.nombre as lider")
            ->orderByRaw(Colacion::sinMayusculas(self::PUESTO))->orderByRaw(Colacion::sinMayusculas('c.nombre_completo'))->orderBy('c.id');
    }

    /** Base (solo exportación): un registro contado por fila, por código del líder y nombre. */
    private function base(QueryBuilder $contados): QueryBuilder
    {
        return $this->conLugarYLider($contados)
            ->leftJoin('usuarios as k', 'k.id', '=', 'l.coordinador_id')
            ->select('c.nombre_completo', 'c.cedula', 'c.telefono', 'm.departamento', 'm.nombre as municipio_votacion', 'c.mesa')
            ->addSelect('l.codigo as codigo_lider', 'l.nombre as lider')
            ->selectRaw(self::BARRIO.' as barrio')
            ->selectRaw(self::PUESTO.' as puesto')
            ->selectRaw("k.codigo || ' - ' || k.nombre as coordinador")
            ->selectRaw('case when '.self::DUPLICADO.' then ? end as duplicado', [__('informes.si')])
            ->selectRaw('to_char(c.creado_en at time zone ?, '.self::FECHA_LOCAL.') as fecha_registro', [FechaLocal::zona()])
            ->orderByRaw('lower(l.codigo)')->orderByRaw(Colacion::sinMayusculas('c.nombre_completo'))->orderBy('c.id');
    }

    private function conLugarYLider(QueryBuilder $contados): QueryBuilder
    {
        return $this->conPuesto($contados)
            ->join('municipios as m', 'm.id', '=', 'c.municipio_id')
            ->leftJoin('barrios as b', 'b.id', '=', 'c.barrio_id')
            ->join('usuarios as l', 'l.id', '=', 'c.lider_id');
    }

    /**
     * Líderes y coordinadores activos del alcance (RN-03), sin los filtros del informe.
     *
     * @return array{total: int, con_registros: int, activos_24h: int}
     */
    private function equipo(Usuario $quien, CarbonImmutable $ahora): array
    {
        $fila = Usuario::query()->visiblePara($quien)
            ->whereIn('rol', [Rol::Lider->value, Rol::Coordinador->value])
            ->where('activo', true)
            ->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw('count(*) filter (where exists (select 1 from referidos where referidos.lider_id = usuarios.id and referidos.estado = ?)) as con_registros', [EstadoReferido::Activo->value])
            ->selectRaw('count(*) filter (where usuarios.ultimo_acceso >= ?) as activos_24h', [$ahora->subDay()->utc()])
            ->first();

        return [
            'total' => (int) ($fila->total ?? 0),
            'con_registros' => (int) ($fila->con_registros ?? 0),
            'activos_24h' => (int) ($fila->activos_24h ?? 0),
        ];
    }
}

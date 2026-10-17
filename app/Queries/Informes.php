<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\FechaLocal;
use App\Support\FiltrosInforme;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Informes (RF-INF-02, RF-INF-03) sobre los "registros contados": activos, del alcance (RN-02) y
 * con los filtros de RF-INF-01. Las fechas se comparan en UTC con el día local de Colombia (RN-10);
 * "ahora" sale del reloj de la aplicación, no del de la base.
 */
final class Informes
{
    private const int DIAS_GRAFICA = 30;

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

        $cifras = $this->contados($quien, $filtros)->toBase()
            ->selectRaw('count(*) as registros, count(distinct referidos.cedula) as personas')
            ->selectRaw('count(*) filter (where referidos.mesa is null) as sin_mesa')
            ->selectRaw('count(*) filter (where referidos.creado_en >= ? and referidos.creado_en < ?) as hoy', [$hoy->utc(), $hoy->addDay()->utc()])
            ->selectRaw('count(*) filter (where referidos.creado_en >= ?) as ultimos_7_dias', [$ahora->subDays(7)->utc()])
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
            'personas_duplicadas' => $this->contados($quien, $filtros)->duplicados()->distinct()->count('referidos.cedula'),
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

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Enums\TipoInforme;
use App\Models\Usuario;
use App\Queries\CoberturaMesas;
use App\Queries\CrucesDuplicados;
use App\Queries\Informes;
use App\Support\FechaLocal;
use App\Support\FiltrosInforme;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TableroController extends Controller
{
    private const int LIDERES = 5;

    private const int BARRIOS = 6;

    /**
     * RF-INF-06 (MEJORA-07): Inicio. Cifras de los registros contados sin filtros (las mismas de
     * Informes); a los supervisores, también cruces, cobertura y la tabla de líderes. Los barrios y
     * los líderes llegan diferidos. Al líder nunca se le arma nada de otros líderes.
     */
    public function __invoke(Request $request, Informes $informes, CrucesDuplicados $cruces, CoberturaMesas $cobertura): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $sinFiltros = new FiltrosInforme;
        $supervisor = $quien->rol->esSupervisor();
        $admin = $quien->rol === Rol::Admin;

        return Inertia::render('Inicio/Index', [
            'supervisor' => $supervisor,
            'admin' => $admin,
            'hoy' => FechaLocal::hoy(),
            'actualizado' => CarbonImmutable::now()->utc()->toIso8601String(),
            // En closures: una recarga parcial (las diferidas) no vuelve a calcular las cifras.
            'resumen' => fn (): array => $informes->resumen($quien, $sinFiltros),
            'barrios' => Inertia::defer(fn (): array => $this->barrios($informes, $quien, $sinFiltros), 'barrios'),
            ...($supervisor ? [
                'cruces' => fn (): int => $cruces->contar($quien),
                'mesas' => fn (): array => $cobertura->totales(),
                'lideres' => Inertia::defer(fn (): array => $this->lideres($informes, $quien, $sinFiltros, $admin), 'lideres'),
            ] : []),
        ]);
    }

    /** @return array{filas: list<array{barrio: string, personas: int}>, total: int} */
    private function barrios(Informes $informes, Usuario $quien, FiltrosInforme $filtros): array
    {
        ['filas' => $filas, 'total' => $total] = $informes->tabla(TipoInforme::Barrios, $quien, $filtros)->primeras(self::BARRIOS);

        return [
            'filas' => array_map(fn (array $fila): array => [
                'barrio' => (string) $fila['barrio'],
                'personas' => (int) $fila['personas'],
            ], $filas),
            'total' => $total,
        ];
    }

    /**
     * La columna de coordinador solo le sirve al administrador: los líderes del coordinador son suyos.
     *
     * @return array{filas: list<array{codigo: string, nombre: string, coordinador: string|null, registros: int, duplicados: int, ultimo_registro: string|null, activo: bool}>, total: int}
     */
    private function lideres(Informes $informes, Usuario $quien, FiltrosInforme $filtros, bool $admin): array
    {
        ['filas' => $filas, 'total' => $total] = $informes->tabla(TipoInforme::Lideres, $quien, $filtros)->primeras(self::LIDERES);

        return [
            'filas' => array_map(fn (array $fila): array => [
                'codigo' => (string) $fila['codigo'],
                'nombre' => (string) $fila['nombre'],
                'coordinador' => $admin && $fila['coordinador'] !== null ? (string) $fila['coordinador'] : null,
                'registros' => (int) $fila['registros'],
                'duplicados' => (int) $fila['duplicados'],
                'ultimo_registro' => $fila['ultimo_registro'] === null ? null : (string) $fila['ultimo_registro'],
                'activo' => $fila['estado'] === __('informes.activo'),
            ], $filas),
            'total' => $total,
        ];
    }
}

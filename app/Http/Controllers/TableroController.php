<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Rol;
use App\Enums\TipoInforme;
use App\Models\Usuario;
use App\Queries\CoberturaMesas;
use App\Queries\CrucesDuplicados;
use App\Queries\Informes;
use App\Queries\MapaCampana;
use App\Support\FechaLocal;
use App\Support\FiltrosInforme;
use App\Support\FiltrosMapa;
use App\Support\Mapas;
use App\Support\Mapas\Ubicador;
use App\Support\MunicipioPredeterminado;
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
     * los líderes llegan diferidos, y a los supervisores el mapa del municipio. Al líder nunca se
     * le arma nada de otros líderes.
     */
    public function __invoke(Request $request, Informes $informes, CrucesDuplicados $cruces, CoberturaMesas $cobertura, Mapas $mapas, MapaCampana $mapa): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $sinFiltros = new FiltrosInforme;
        // El candidato ve el tablero de toda la campaña, como el administrador (RN-23).
        $supervisor = $quien->rol->veComoSupervisor();
        $admin = $quien->rol->veTodo();
        $cifras = null;
        $resumen = function () use (&$cifras, $informes, $quien, $sinFiltros): array {
            return $cifras ??= $informes->resumen($quien, $sinFiltros);
        };

        return Inertia::render('Inicio/Index', [
            'supervisor' => $supervisor,
            'admin' => $admin,
            'lectura' => $quien->rol === Rol::Candidato,
            'hoy' => FechaLocal::hoy(),
            'actualizado' => CarbonImmutable::now()->utc()->toIso8601String(),
            // En closures: una recarga parcial (las diferidas) no vuelve a calcular las cifras.
            'resumen' => $resumen,
            'barrios' => Inertia::defer(fn (): array => $this->barrios($informes, $quien, $sinFiltros), 'barrios'),
            ...($supervisor ? [
                // Para el administrador los cruces son las personas duplicadas del resumen (toda la
                // campaña, RF-DUP-01): no se vuelve a agrupar la tabla.
                'cruces' => fn (): int => $admin ? $resumen()['personas_duplicadas'] : $cruces->contar($quien),
                'mesas' => fn (): array => $cobertura->totales(),
                'lideres' => Inertia::defer(fn (): array => $this->lideres($informes, $quien, $sinFiltros, $admin), 'lideres'),
                // En el grupo de los barrios: Inicio sigue siendo a lo más tres peticiones (RF-INF-06).
                'mapa' => Inertia::defer(fn (): ?array => $this->mapa($mapas, $mapa, $quien), 'barrios'),
            ] : []),
        ]);
    }

    /**
     * Mapa del municipio predeterminado (RF-INF-06): pestañas "Casco urbano" y "Veredas" según su
     * archivo, con las zonas del alcance sin filtros (RF-MAP-02); null si no tiene esos niveles.
     *
     * @return array{niveles: list<array{clave: string, titulo: string, archivo: string}>, municipio: string, datos: array{barrios: list<array{nombre: string, referidos: int, lideres: int}>, veredas: list<array{nombre: string, referidos: int, lideres: int}>|null, casco: int|null}}|null
     */
    private function mapa(Mapas $mapas, MapaCampana $mapa, Usuario $quien): ?array
    {
        $municipio = MunicipioPredeterminado::municipio();
        $ubicador = Ubicador::de($mapas, $municipio->departamento, $municipio->nombre);

        if ($ubicador === null) {
            return null;
        }

        $niveles = [];

        // El casco urbano primero.
        $disponibles = $mapas->niveles($municipio->departamento, $municipio->nombre);

        foreach (['barrios', 'veredas'] as $clave) {
            foreach ($disponibles as $nivel) {
                if ($nivel['clave'] === $clave) {
                    $niveles[] = [...$nivel, 'titulo' => __("mapa.pestanas_inicio.{$clave}")];
                }
            }
        }

        ['barrios' => $barrios, 'veredas' => $veredas, 'casco' => $casco] = $mapa->zonas($quien, new FiltrosMapa, $municipio, $ubicador);

        return [
            'niveles' => $niveles,
            'municipio' => $municipio->nombre,
            'datos' => ['barrios' => $barrios, 'veredas' => $veredas, 'casco' => $casco],
        ];
    }

    /** @return array{filas: list<array{barrio: string, municipio: string, personas: int}>, total: int} */
    private function barrios(Informes $informes, Usuario $quien, FiltrosInforme $filtros): array
    {
        ['filas' => $filas, 'total' => $total] = $informes->tabla(TipoInforme::Barrios, $quien, $filtros)->primeras(self::BARRIOS);

        return [
            'filas' => array_map(fn (array $fila): array => [
                'barrio' => (string) $fila['barrio'],
                'municipio' => (string) $fila['municipio'],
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

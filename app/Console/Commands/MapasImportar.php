<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\MapaNoImportable;
use App\Models\Municipio;
use App\Support\Mapas;
use App\Support\Mapas\ImportadorGeoJson;
use App\Support\Mapas\Proyeccion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Convierte capas GeoJSON al formato de mapas (doc 04 §7.6) y escribe el archivo en la carpeta de
 * mapas; al terminar lo revisa con `mapas:validar`. Los alias y la `nota` se agregan a mano.
 */
#[Signature('mapas:importar
    {departamento : Departamento, como en la tabla de municipios}
    {municipio? : Municipio (sin él se importa el departamento con --municipios)}
    {--veredas= : GeoJSON de las veredas (con la zona del casco urbano)}
    {--barrios= : GeoJSON de los barrios del casco urbano}
    {--borde= : GeoJSON del límite del municipio (obligatorio con veredas)}
    {--municipios= : GeoJSON de los municipios del departamento}
    {--nombre=NOMBRE : Propiedad que trae el nombre de cada zona}
    {--nombre-barrios= : Propiedad del nombre en la capa de barrios (si no, la de --nombre)}
    {--casco= : Nombre de la zona de la capa de veredas que es el casco urbano}
    {--fuente= : Entidad y documento de donde salió el plano}
    {--lado=1600 : Lado mayor del lienzo}
    {--forzar : Reemplaza el archivo si ya existe}')]
#[Description('Convierte capas GeoJSON al formato de mapas de la campaña (doc 04 §7.6)')]
class MapasImportar extends Command
{
    private int $descartadas = 0;

    public function handle(Mapas $mapas, ImportadorGeoJson $importador): int
    {
        try {
            [$ruta, $datos] = $this->opcion('municipios') !== null
                ? $this->departamento($mapas, $importador)
                : $this->municipio($mapas, $importador);
        } catch (MapaNoImportable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        File::ensureDirectoryExists(dirname($ruta));
        File::put($ruta, json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        $this->line(__('mapas.importar.descartadas', ['total' => $this->descartadas]));
        $this->info(__('mapas.importar.escrito', ['archivo' => $ruta]));

        return $this->call('mapas:validar', ['archivo' => $ruta]);
    }

    /**
     * @return array{string, array<string, mixed>}
     *
     * @throws MapaNoImportable
     */
    private function departamento(Mapas $mapas, ImportadorGeoJson $importador): array
    {
        $departamento = $this->texto('departamento');
        $fuente = $this->fuente();
        $lado = $this->lado();

        if (! Municipio::query()->where('departamento', $departamento)->exists()) {
            throw new MapaNoImportable(__('mapas.archivo.departamento', ['departamento' => $departamento]));
        }

        $ruta = $this->libre($mapas, $mapas->rutaDepartamento($departamento));
        $capa = $this->capa($importador, (string) $this->opcion('municipios'), $this->propiedad());
        $proyeccion = new Proyeccion($this->puntos($capa['zonas']), $lado);

        return [$ruta, [
            'formato' => Mapas::FORMATO,
            'departamento' => $departamento,
            'fuente' => $fuente,
            'lienzo' => [$proyeccion->ancho, $proyeccion->alto],
            'zonas' => $this->zonas($importador, $capa, $proyeccion, __('mapas.niveles.municipios')),
        ]];
    }

    /**
     * @return array{string, array<string, mixed>}
     *
     * @throws MapaNoImportable
     */
    private function municipio(Mapas $mapas, ImportadorGeoJson $importador): array
    {
        $departamento = $this->texto('departamento');
        $municipio = $this->argument('municipio');
        $fuente = $this->fuente();
        $lado = $this->lado();
        [$veredas, $barrios, $borde] = [$this->opcion('veredas'), $this->opcion('barrios'), $this->opcion('borde')];

        if (! is_string($municipio) || trim($municipio) === '') {
            throw new MapaNoImportable(__('mapas.importar.falta_municipio'));
        }

        if (! Municipio::query()->where('departamento', $departamento)->where('nombre', $municipio)->exists()) {
            throw new MapaNoImportable(__('mapas.archivo.municipio', ['municipio' => "{$departamento}/{$municipio}"]));
        }

        if ($veredas === null && $barrios === null) {
            throw new MapaNoImportable(__('mapas.importar.sin_capas'));
        }

        $ruta = $this->libre($mapas, $mapas->rutaMunicipio($departamento, $municipio));
        $datos = ['formato' => Mapas::FORMATO, 'departamento' => $departamento, 'municipio' => $municipio];

        if ($veredas !== null) {
            $datos['veredas'] = $this->veredas($importador, $veredas, $borde, $fuente, $lado);
        }

        if ($barrios !== null) {
            $capa = $this->capa($importador, $barrios, $this->opcion('nombre-barrios') ?? $this->propiedad());
            $proyeccion = new Proyeccion($this->puntos($capa['zonas']), $lado);

            $datos['barrios'] = [
                'fuente' => $fuente,
                'lienzo' => [$proyeccion->ancho, $proyeccion->alto],
                'zonas' => $this->zonas($importador, $capa, $proyeccion, __('mapas.niveles.barrios')),
            ];
        }

        return [$ruta, $datos];
    }

    /**
     * Veredas, casco y borde comparten el lienzo; el casco se separa de las veredas.
     *
     * @return array<string, mixed>
     *
     * @throws MapaNoImportable
     */
    private function veredas(ImportadorGeoJson $importador, string $veredas, ?string $borde, string $fuente, int $lado): array
    {
        if ($borde === null) {
            throw new MapaNoImportable(__('mapas.importar.falta_borde'));
        }

        $capa = $this->capa($importador, $veredas, $this->propiedad());
        $nombreCasco = $this->opcion('casco');

        if ($nombreCasco === null) {
            throw new MapaNoImportable(__('mapas.importar.falta_casco'));
        }

        $casco = $capa['zonas'][$nombreCasco] ?? null;

        if ($casco === null) {
            throw new MapaNoImportable(__('mapas.importar.casco_inexistente', ['casco' => $nombreCasco, 'archivo' => basename($veredas)]));
        }

        unset($capa['zonas'][$nombreCasco]);
        $limite = $importador->todos($borde);
        $proyeccion = new Proyeccion([...$this->puntos($capa['zonas']), ...$this->puntos([$casco]), ...$this->puntos([$limite])], $lado);
        $contornosCasco = $importador->contornos($casco, $proyeccion);

        if ($contornosCasco === []) {
            throw new MapaNoImportable(__('mapas.importar.casco_vacio', ['casco' => $nombreCasco]));
        }
        $this->line(__('mapas.importar.casco', ['casco' => $nombreCasco]));

        return [
            'fuente' => $fuente,
            'lienzo' => [$proyeccion->ancho, $proyeccion->alto],
            'borde' => $importador->trazado($importador->contornos($limite, $proyeccion)),
            'casco' => ['trazado' => $importador->trazado($contornosCasco), 'rotulo' => $importador->rotulo($contornosCasco)],
            'zonas' => $this->zonas($importador, $capa, $proyeccion, __('mapas.niveles.veredas')),
        ];
    }

    /**
     * @return array{zonas: array<string, list<list<array{float, float}>>>, unidas: int, descartadas: int}
     *
     * @throws MapaNoImportable
     */
    private function capa(ImportadorGeoJson $importador, string $ruta, string $propiedad): array
    {
        $capa = $importador->capa($ruta, $propiedad);
        $this->descartadas += $capa['descartadas'];

        if ($capa['zonas'] === []) {
            throw new MapaNoImportable(__('mapas.importar.sin_zonas', ['archivo' => basename($ruta)]));
        }

        return $capa;
    }

    /**
     * Zonas en el formato de §7.3, con el resumen del nivel.
     *
     * @param  array{zonas: array<string, list<list<array{float, float}>>>, unidas: int, descartadas: int}  $capa
     * @return list<array{nombre: string, trazado: string, rotulo: array{float|int, float|int}}>
     */
    private function zonas(ImportadorGeoJson $importador, array $capa, Proyeccion $proyeccion, string $nivel): array
    {
        $zonas = [];

        foreach ($capa['zonas'] as $nombre => $anillos) {
            $contornos = $importador->contornos($anillos, $proyeccion);

            if ($contornos === []) {
                $this->descartadas++;

                continue;
            }

            $zonas[] = ['nombre' => (string) $nombre, 'trazado' => $importador->trazado($contornos), 'rotulo' => $importador->rotulo($contornos)];
        }

        $this->line($capa['unidas'] > 0
            ? __('mapas.importar.nivel_unidas', ['nivel' => $nivel, 'zonas' => count($zonas), 'unidas' => $capa['unidas']])
            : __('mapas.importar.nivel', ['nivel' => $nivel, 'zonas' => count($zonas)]));

        return $zonas;
    }

    /**
     * @param  iterable<list<list<array{float, float}>>>  $zonas
     * @return list<array{float, float}>
     */
    private function puntos(iterable $zonas): array
    {
        $puntos = [];

        foreach ($zonas as $anillos) {
            foreach ($anillos as $anillo) {
                array_push($puntos, ...$anillo);
            }
        }

        return $puntos;
    }

    /** @throws MapaNoImportable */
    private function libre(Mapas $mapas, string $ruta): string
    {
        if (is_file($ruta) && ! $this->option('forzar')) {
            throw new MapaNoImportable(__('mapas.importar.existe', ['archivo' => str_replace($mapas->carpeta().'/', '', $ruta)]));
        }

        return $ruta;
    }

    /** @throws MapaNoImportable */
    private function fuente(): string
    {
        return $this->opcion('fuente') ?? throw new MapaNoImportable(__('mapas.importar.falta_fuente'));
    }

    /** @throws MapaNoImportable */
    private function lado(): int
    {
        $lado = filter_var($this->option('lado'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 300, 'max_range' => 4000]]);

        return $lado === false ? throw new MapaNoImportable(__('mapas.importar.lado')) : $lado;
    }

    private function propiedad(): string
    {
        return $this->opcion('nombre') ?? 'NOMBRE';
    }

    private function texto(string $argumento): string
    {
        $valor = $this->argument($argumento);

        return is_string($valor) ? trim($valor) : '';
    }

    /** Opción de texto; vacía o ausente ⇒ null. */
    private function opcion(string $nombre): ?string
    {
        $valor = $this->option($nombre);

        return is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
    }
}

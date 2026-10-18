<?php

declare(strict_types=1);

namespace App\Support\Mapas;

use App\Exceptions\MapaNoImportable;
use JsonException;

/**
 * Conversión de GeoJSON (longitud y latitud, `Polygon` o `MultiPolygon`) al formato de mapas
 * (doc 04 §7.6), en PHP puro: lee las capas, une las geometrías con el mismo nombre, proyecta,
 * simplifica a 1 unidad del lienzo, redondea a un decimal y pone el rótulo dentro de la parte
 * más grande de cada zona.
 *
 * @phpstan-type Anillos list<list<array{float, float}>>
 */
final class ImportadorGeoJson
{
    /** Tolerancia de la simplificación, en unidades del lienzo. */
    private const float TOLERANCIA = 1.0;

    /** Puntos por lado de la rejilla con que se busca el rótulo. */
    private const int REJILLA = 40;

    /**
     * Zonas de una capa por nombre (en el orden en que aparecen), cuántas geometrías se unieron a
     * una zona ya leída y cuántas se descartaron (sin nombre o de otro tipo).
     *
     * @return array{zonas: array<string, Anillos>, unidas: int, descartadas: int}
     *
     * @throws MapaNoImportable
     */
    public function capa(string $ruta, string $propiedad): array
    {
        $zonas = [];
        $unidas = 0;
        $descartadas = 0;
        $conPropiedad = false;

        foreach ($this->geometrias($ruta) as $geometria) {
            $propiedades = is_array($geometria['properties'] ?? null) ? $geometria['properties'] : [];
            $valor = $propiedades[$propiedad] ?? null;
            $conPropiedad = $conPropiedad || array_key_exists($propiedad, $propiedades);
            $nombre = is_scalar($valor) ? trim((string) preg_replace('/\s+/u', ' ', (string) $valor)) : '';
            $anillos = $this->anillos($geometria['geometry'] ?? null);

            if ($nombre === '' || $anillos === []) {
                $descartadas++;

                continue;
            }

            if (isset($zonas[$nombre])) {
                $unidas++;
                $zonas[$nombre] = [...$zonas[$nombre], ...$anillos];
            } else {
                $zonas[$nombre] = $anillos;
            }
        }

        if (! $conPropiedad) {
            throw new MapaNoImportable(__('mapas.importar.sin_propiedad', ['archivo' => basename($ruta), 'propiedad' => $propiedad]));
        }

        return ['zonas' => $zonas, 'unidas' => $unidas, 'descartadas' => $descartadas];
    }

    /**
     * Todos los anillos de un archivo, sin mirar los nombres (el límite del municipio).
     *
     * @return Anillos
     *
     * @throws MapaNoImportable
     */
    public function todos(string $ruta): array
    {
        $anillos = [];

        foreach ($this->geometrias($ruta) as $geometria) {
            $anillos = [...$anillos, ...$this->anillos($geometria['geometry'] ?? null)];
        }

        if ($anillos === []) {
            throw new MapaNoImportable(__('mapas.importar.sin_poligonos', ['archivo' => basename($ruta)]));
        }

        return $anillos;
    }

    /**
     * Contornos de la zona en el lienzo: proyectados, simplificados y redondeados. Los que quedan
     * con menos de tres puntos se descartan.
     *
     * @param  Anillos  $anillos
     * @return Anillos
     */
    public function contornos(array $anillos, Proyeccion $proyeccion): array
    {
        $contornos = [];

        foreach ($anillos as $anillo) {
            $puntos = array_map(fn (array $p): array => $proyeccion->aplicar($p[0], $p[1]), $anillo);
            $limpio = [];

            foreach ($this->simplificarAnillo($puntos) as [$x, $y]) {
                $punto = [round($x, 1), round($y, 1)];

                if ($limpio === [] || $limpio[count($limpio) - 1] !== $punto) {
                    $limpio[] = $punto;
                }
            }

            if (count($limpio) > 1 && $limpio[0] === $limpio[count($limpio) - 1]) {
                array_pop($limpio);
            }

            if (count($limpio) >= 3) {
                $contornos[] = $limpio;
            }
        }

        return $contornos;
    }

    /** @param  Anillos  $contornos */
    public function trazado(array $contornos): string
    {
        return implode(' ', array_map(
            fn (array $contorno): string => 'M'.implode(' ', array_map(
                fn (array $p): string => $this->numero($p[0]).','.$this->numero($p[1]),
                $contorno,
            )).'Z',
            $contornos,
        ));
    }

    /**
     * Punto del rótulo: dentro de la parte más grande, lo más lejos posible de los bordes de la
     * zona (rejilla de 40 × 40), con un decimal.
     *
     * @param  Anillos  $contornos
     * @return array{float|int, float|int}
     */
    public function rotulo(array $contornos): array
    {
        $zona = Trazado::leer($this->trazado($contornos));
        $mayor = $contornos[0];

        foreach ($contornos as $contorno) {
            if ($this->area($contorno) > $this->area($mayor)) {
                $mayor = $contorno;
            }
        }

        $parte = Trazado::leer($this->trazado([$mayor]));
        [$izquierda, $arriba, $derecha, $abajo] = [INF, INF, -INF, -INF];

        foreach ($mayor as [$px, $py]) {
            [$izquierda, $derecha] = [min($izquierda, $px), max($derecha, $px)];
            [$arriba, $abajo] = [min($arriba, $py), max($abajo, $py)];
        }

        $pasoX = ($derecha - $izquierda) / self::REJILLA;
        $pasoY = ($abajo - $arriba) / self::REJILLA;
        $mejor = null;
        $distancia = -1.0;

        for ($i = 1; $i < self::REJILLA; $i++) {
            for ($j = 1; $j < self::REJILLA; $j++) {
                $x = round($izquierda + $i * $pasoX, 1);
                $y = round($arriba + $j * $pasoY, 1);

                if (! $zona->contiene($x, $y) || ! $parte->contiene($x, $y)) {
                    continue;
                }

                $d = $this->distanciaAlBorde($contornos, $x, $y);

                if ($d > $distancia) {
                    [$mejor, $distancia] = [[$x, $y], $d];
                }
            }
        }

        // Una zona muy delgada puede no tener ningún punto de la rejilla: se prueban los puntos
        // medios entre sus vértices.
        if ($mejor === null) {
            $vertices = array_slice($mayor, 0, 60);

            foreach ($vertices as $i => $a) {
                foreach (array_slice($vertices, $i + 2) as $b) {
                    [$x, $y] = [round(($a[0] + $b[0]) / 2, 1), round(($a[1] + $b[1]) / 2, 1)];

                    if ($zona->contiene($x, $y) && $parte->contiene($x, $y)) {
                        $d = $this->distanciaAlBorde($contornos, $x, $y);

                        if ($d > $distancia) {
                            [$mejor, $distancia] = [[$x, $y], $d];
                        }
                    }
                }
            }
        }

        [$x, $y] = $mejor ?? $mayor[0];

        return [$this->compacto($x), $this->compacto($y)];
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws MapaNoImportable
     */
    private function geometrias(string $ruta): array
    {
        if (! is_file($ruta)) {
            throw new MapaNoImportable(__('mapas.validar.no_existe', ['ruta' => $ruta]));
        }

        try {
            $datos = json_decode((string) file_get_contents($ruta), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $datos = null;
        }

        $geometrias = is_array($datos) && ($datos['type'] ?? null) === 'FeatureCollection' ? ($datos['features'] ?? null) : null;

        if (! is_array($geometrias) || ! array_is_list($geometrias)) {
            throw new MapaNoImportable(__('mapas.importar.geojson', ['archivo' => basename($ruta)]));
        }

        /** @var list<array<string, mixed>> */
        return array_values(array_filter($geometrias, is_array(...)));
    }

    /**
     * Anillos de un `Polygon` o de todas las partes de un `MultiPolygon` (con sus huecos); otro
     * tipo no aporta nada.
     *
     * @return Anillos
     */
    private function anillos(mixed $geometria): array
    {
        $tipo = is_array($geometria) ? ($geometria['type'] ?? null) : null;
        $coordenadas = is_array($geometria) && is_array($geometria['coordinates'] ?? null) ? $geometria['coordinates'] : [];

        $poligonos = match ($tipo) {
            'Polygon' => [$coordenadas],
            'MultiPolygon' => $coordenadas,
            default => [],
        };

        $anillos = [];

        foreach ($poligonos as $poligono) {
            foreach (is_array($poligono) ? $poligono : [] as $anillo) {
                $puntos = [];

                foreach (is_array($anillo) ? $anillo : [] as $posicion) {
                    if (is_array($posicion) && is_numeric($posicion[0] ?? null) && is_numeric($posicion[1] ?? null)) {
                        $puntos[] = [(float) $posicion[0], (float) $posicion[1]];
                    }
                }

                if (count($puntos) >= 4) {
                    $anillos[] = $puntos;
                }
            }
        }

        return $anillos;
    }

    /**
     * Douglas-Peucker sobre un anillo cerrado: se parte en el punto más lejano del primero y se
     * simplifica cada mitad.
     *
     * @param  list<array{float, float}>  $puntos
     * @return list<array{float, float}>
     */
    private function simplificarAnillo(array $puntos): array
    {
        if (count($puntos) > 1 && $puntos[0] === $puntos[count($puntos) - 1]) {
            array_pop($puntos);
        }

        if (count($puntos) < 4) {
            return $puntos;
        }

        $lejano = 0;
        $distancia = -1.0;

        foreach ($puntos as $i => $punto) {
            $d = hypot($punto[0] - $puntos[0][0], $punto[1] - $puntos[0][1]);

            if ($d > $distancia) {
                [$lejano, $distancia] = [$i, $d];
            }
        }

        $ida = $this->simplificar(array_slice($puntos, 0, $lejano + 1));
        $vuelta = $this->simplificar([...array_slice($puntos, $lejano), $puntos[0]]);

        return [...array_slice($ida, 0, -1), ...array_slice($vuelta, 0, -1)];
    }

    /**
     * @param  list<array{float, float}>  $puntos
     * @return list<array{float, float}>
     */
    private function simplificar(array $puntos): array
    {
        $ultimo = count($puntos) - 1;

        if ($ultimo < 2) {
            return $puntos;
        }

        $indice = 0;
        $distancia = 0.0;

        for ($i = 1; $i < $ultimo; $i++) {
            $d = $this->distanciaASegmento($puntos[$i], $puntos[0], $puntos[$ultimo]);

            if ($d > $distancia) {
                [$indice, $distancia] = [$i, $d];
            }
        }

        if ($distancia <= self::TOLERANCIA) {
            return [$puntos[0], $puntos[$ultimo]];
        }

        $izquierda = $this->simplificar(array_slice($puntos, 0, $indice + 1));

        return [...array_slice($izquierda, 0, -1), ...$this->simplificar(array_slice($puntos, $indice))];
    }

    /**
     * @param  array{float, float}  $p
     * @param  array{float, float}  $a
     * @param  array{float, float}  $b
     */
    private function distanciaASegmento(array $p, array $a, array $b): float
    {
        [$dx, $dy] = [$b[0] - $a[0], $b[1] - $a[1]];
        $largo = $dx * $dx + $dy * $dy;
        $t = $largo == 0.0 ? 0.0 : max(0.0, min(1.0, (($p[0] - $a[0]) * $dx + ($p[1] - $a[1]) * $dy) / $largo));

        return hypot($p[0] - $a[0] - $t * $dx, $p[1] - $a[1] - $t * $dy);
    }

    /** @param  Anillos  $contornos */
    private function distanciaAlBorde(array $contornos, float $x, float $y): float
    {
        $minima = INF;

        foreach ($contornos as $contorno) {
            $anterior = $contorno[count($contorno) - 1];

            foreach ($contorno as $punto) {
                $minima = min($minima, $this->distanciaASegmento([$x, $y], $anterior, $punto));
                $anterior = $punto;
            }
        }

        return $minima;
    }

    /** @param  list<array{float, float}>  $contorno */
    private function area(array $contorno): float
    {
        $suma = 0.0;
        $n = count($contorno);

        for ($i = 0; $i < $n; $i++) {
            [$x1, $y1] = $contorno[$i];
            [$x2, $y2] = $contorno[($i + 1) % $n];
            $suma += $x1 * $y2 - $x2 * $y1;
        }

        return abs($suma) / 2;
    }

    private function numero(float $valor): string
    {
        $texto = number_format($valor, 1, '.', '');

        return str_ends_with($texto, '.0') ? substr($texto, 0, -2) : $texto;
    }

    private function compacto(float $valor): float|int
    {
        $redondeado = round($valor, 1);

        return $redondeado == floor($redondeado) ? (int) $redondeado : $redondeado;
    }
}

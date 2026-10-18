<?php

declare(strict_types=1);

namespace App\Support\Mapas;

/**
 * Proyección de longitud y latitud (WGS 84) al lienzo de un mapa (doc 04 §7.6): la longitud se
 * escala por el coseno de la latitud media (a escala de un municipio no se nota la deformación),
 * el lado mayor mide `$lado`, se conserva la proporción y queda un margen del 2 %. El norte
 * queda arriba.
 */
final readonly class Proyeccion
{
    private const float MARGEN = 0.02;

    public int $ancho;

    public int $alto;

    private float $coseno;

    private float $escala;

    private float $margen;

    private float $oeste;

    private float $norte;

    /** @param  list<array{float, float}>  $puntos  [longitud, latitud] de todo lo que comparte el lienzo */
    public function __construct(array $puntos, int $lado)
    {
        [$oeste, $sur, $este, $norte] = [INF, INF, -INF, -INF];

        foreach ($puntos as [$longitud, $latitud]) {
            [$oeste, $este] = [min($oeste, $longitud), max($este, $longitud)];
            [$sur, $norte] = [min($sur, $latitud), max($norte, $latitud)];
        }

        $this->norte = $norte;
        $this->coseno = cos(deg2rad(($sur + $norte) / 2));
        $this->oeste = $oeste * $this->coseno;

        $dx = $este * $this->coseno - $this->oeste;
        $dy = $this->norte - $sur;
        $this->margen = $lado * self::MARGEN;
        $this->escala = ($lado - 2 * $this->margen) / max($dx, $dy, 1e-9);
        $this->ancho = (int) round($dx * $this->escala + 2 * $this->margen);
        $this->alto = (int) round($dy * $this->escala + 2 * $this->margen);
    }

    /** @return array{float, float} [x, y] en unidades del lienzo */
    public function aplicar(float $longitud, float $latitud): array
    {
        return [
            $this->margen + ($longitud * $this->coseno - $this->oeste) * $this->escala,
            $this->margen + ($this->norte - $latitud) * $this->escala,
        ];
    }
}

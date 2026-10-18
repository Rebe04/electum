<?php

declare(strict_types=1);

namespace App\Support\Mapas;

use App\Support\Mapas;

/**
 * Coincidencia de nombres barrio ↔ zona del plano (RF-MAP-03): cada nombre de la lista se
 * normaliza y se busca entre los nombres y alias de las veredas y los barrios del municipio.
 * Un nombre que empieza por "Vereda " o "Vda"/"Vda." se busca primero entre las veredas.
 */
final readonly class Ubicador
{
    /**
     * @param  array<string, string>|null  $veredas  nombre o alias normalizado ⇒ zona; null sin nivel
     * @param  array<string, string>|null  $barrios  ídem
     */
    private function __construct(public ?array $veredas, public ?array $barrios) {}

    /** El del municipio, o null si no tiene archivo con veredas ni barrios. */
    public static function de(Mapas $mapas, string $departamento, string $municipio): ?self
    {
        $veredas = self::indice($mapas->zonas($departamento, $municipio, 'veredas'));
        $barrios = self::indice($mapas->zonas($departamento, $municipio, 'barrios'));

        return $veredas === null && $barrios === null ? null : new self($veredas, $barrios);
    }

    /**
     * Nivel y zona donde cae el nombre de la lista, o null si no está en el plano.
     *
     * @return array{nivel: 'veredas'|'barrios', zona: string}|null
     */
    public function ubicar(string $nombre): ?array
    {
        $clave = Mapas::normalizar($nombre);
        $orden = preg_match('/^(vereda|vda\.?)\s/i', trim($nombre)) === 1 ? ['veredas', 'barrios'] : ['barrios', 'veredas'];

        foreach ($orden as $nivel) {
            $zona = $this->{$nivel}[$clave] ?? null;

            if ($zona !== null) {
                return ['nivel' => $nivel, 'zona' => $zona];
            }
        }

        return null;
    }

    /**
     * @param  list<array{nombre: string, alias: list<string>}>|null  $zonas
     * @return array<string, string>|null
     */
    private static function indice(?array $zonas): ?array
    {
        if ($zonas === null) {
            return null;
        }

        $indice = [];

        foreach ($zonas as $zona) {
            foreach ([$zona['nombre'], ...$zona['alias']] as $nombre) {
                $indice[Mapas::normalizar($nombre)] ??= $zona['nombre'];
            }
        }

        return $indice;
    }
}

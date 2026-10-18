<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use JsonException;
use SplFileInfo;

/**
 * Archivos de mapa de la campaña (RF-MAP-04, doc 04 §7): `{departamento}.json` y
 * `{departamento}/{municipio}.json` dentro de public/geo. Agregar un municipio es agregar sus
 * archivos; nada depende de nombres fijos en el código (D-6).
 */
final class Mapas
{
    /** Versión del formato que entiende la aplicación. */
    public const FORMATO = 1;

    /** Prefijos que se quitan al comparar nombres (RF-MAP-03, paso 4). */
    private const PREFIJOS = ['barrio', 'vereda', 'urbanizacion', 'urb', 'conjunto', 'b', 'br', 'vda'];

    /** Artículos que se quitan al comparar nombres (RF-MAP-03, paso 5). */
    private const ARTICULOS = ['el', 'la', 'los', 'las'];

    /** @var array<string, array<string, mixed>|null> archivos ya leídos en esta petición */
    private array $leidos = [];

    public function __construct(private readonly ?string $carpeta = null) {}

    public function carpeta(): string
    {
        return $this->carpeta ?? public_path('geo');
    }

    /** "San Martín" → "san-martin", "Bogotá D.C." → "bogota-d-c" (doc 04 §7.1). */
    public static function archivo(string $texto): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($texto))), '-');
    }

    /**
     * Nombre comparable de un barrio, vereda o zona (RF-MAP-03): sin tildes, en minúsculas, sin
     * signos, sin un prefijo inicial y sin un artículo inicial. Un nombre que solo es un prefijo
     * o un artículo se deja como está.
     */
    public static function normalizar(string $nombre): string
    {
        $texto = Str::squish((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($nombre))));

        foreach ([self::PREFIJOS, self::ARTICULOS] as $palabras) {
            [$primera, $resto] = array_pad(explode(' ', $texto, 2), 2, '');

            if ($resto !== '' && in_array($primera, $palabras, true)) {
                $texto = $resto;
            }
        }

        return $texto;
    }

    public function rutaDepartamento(string $departamento): string
    {
        return $this->carpeta().'/'.self::archivo($departamento).'.json';
    }

    public function rutaMunicipio(string $departamento, string $municipio): string
    {
        return $this->carpeta().'/'.self::archivo($departamento).'/'.self::archivo($municipio).'.json';
    }

    /**
     * Límites municipales del departamento (nivel 1), o null si no hay archivo.
     *
     * @return array<string, mixed>|null
     */
    public function departamento(string $departamento): ?array
    {
        return $this->leer($this->rutaDepartamento($departamento));
    }

    /**
     * Veredas y barrios del municipio (niveles 2 y 3), o null si no hay archivo.
     *
     * @return array<string, mixed>|null
     */
    public function municipio(string $departamento, string $municipio): ?array
    {
        return $this->leer($this->rutaMunicipio($departamento, $municipio));
    }

    /**
     * Niveles del mapa que existen para el municipio (RF-MAP-04): el departamento si hay archivo
     * del departamento; veredas y barrios si el archivo del municipio los trae. Cada uno con la
     * URL de su archivo estático, con la fecha de cambio para que el navegador no use uno viejo.
     *
     * @return list<array{clave: 'departamento'|'veredas'|'barrios', archivo: string}>
     */
    public function niveles(string $departamento, string $municipio): array
    {
        $niveles = [];

        if ($this->departamento($departamento) !== null) {
            $niveles[] = ['clave' => 'departamento', 'archivo' => $this->url($this->rutaDepartamento($departamento))];
        }

        $datos = $this->municipio($departamento, $municipio) ?? [];

        foreach (['veredas', 'barrios'] as $clave) {
            if (is_array($datos[$clave] ?? null)) {
                $niveles[] = ['clave' => $clave, 'archivo' => $this->url($this->rutaMunicipio($departamento, $municipio))];
            }
        }

        return $niveles;
    }

    /**
     * Nombres y alias de las zonas de un nivel del municipio (`veredas` o `barrios`), en el orden
     * del archivo; null si el municipio no tiene archivo o no trae ese nivel.
     *
     * @param  'veredas'|'barrios'  $nivel
     * @return list<array{nombre: string, alias: list<string>}>|null
     */
    public function zonas(string $departamento, string $municipio, string $nivel): ?array
    {
        $zonas = $this->municipio($departamento, $municipio)[$nivel]['zonas'] ?? null;

        if (! is_array($zonas)) {
            return null;
        }

        $lista = [];

        foreach ($zonas as $zona) {
            if (is_array($zona) && is_string($zona['nombre'] ?? null)) {
                $alias = is_array($zona['alias'] ?? null) ? $zona['alias'] : [];
                $lista[] = ['nombre' => $zona['nombre'], 'alias' => array_values(array_filter($alias, is_string(...)))];
            }
        }

        return $lista;
    }

    /**
     * Municipios con archivo de veredas o barrios (RF-LIS-07), en el orden de los archivos.
     *
     * @return list<array{departamento: string, municipio: string}>
     */
    public function municipiosConMapa(): array
    {
        $lista = [];

        foreach ($this->archivos() as $relativa) {
            $datos = str_contains($relativa, '/') ? $this->leer($this->carpeta().'/'.$relativa) : null;
            $departamento = $datos['departamento'] ?? null;
            $municipio = $datos['municipio'] ?? null;

            if (! is_string($departamento) || ! is_string($municipio)) {
                continue;
            }

            if (($this->zonas($departamento, $municipio, 'veredas') ?? []) !== [] || ($this->zonas($departamento, $municipio, 'barrios') ?? []) !== []) {
                $lista[] = ['departamento' => $departamento, 'municipio' => $municipio];
            }
        }

        return $lista;
    }

    /**
     * Todos los archivos de mapa (rutas relativas a la carpeta), en orden.
     *
     * @return list<string>
     */
    public function archivos(): array
    {
        if (! is_dir($this->carpeta())) {
            return [];
        }

        $rutas = collect(File::allFiles($this->carpeta()))
            ->map(fn (SplFileInfo $archivo): string => str_replace($this->carpeta().'/', '', $archivo->getPathname()))
            ->filter(fn (string $ruta): bool => str_ends_with($ruta, '.json') && substr_count($ruta, '/') <= 1)
            ->sort()
            ->all();

        return array_values($rutas);
    }

    /** "/geo/meta/san-martin.json?v=…": la carpeta de mapas se publica en /geo. */
    private function url(string $ruta): string
    {
        return '/geo/'.str_replace($this->carpeta().'/', '', $ruta).'?v='.(int) @filemtime($ruta);
    }

    /** @return array<string, mixed>|null */
    private function leer(string $ruta): ?array
    {
        if (array_key_exists($ruta, $this->leidos)) {
            return $this->leidos[$ruta];
        }

        try {
            $datos = is_file($ruta) ? json_decode((string) file_get_contents($ruta), true, 64, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            $datos = null;
        }

        // Un archivo de otra versión del formato no se usa (doc 04 §7.2).
        /** @var array<string, mixed>|null $leido */
        $leido = is_array($datos) && ($datos['formato'] ?? null) === self::FORMATO ? $datos : null;

        return $this->leidos[$ruta] = $leido;
    }
}

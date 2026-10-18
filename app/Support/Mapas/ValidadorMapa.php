<?php

declare(strict_types=1);

namespace App\Support\Mapas;

use App\Exceptions\TrazadoInvalido;
use App\Http\Requests\Listas\AgregarElementosRequest;
use App\Models\Municipio;
use App\Support\Mapas;
use JsonException;

/**
 * Revisa un archivo de mapa contra el formato de doc 04 §7 (§7.4). Devuelve los problemas por
 * zona (errores) y lo que solo conviene saber (avisos), listos para mostrar.
 */
final class ValidadorMapa
{
    private const PESO_MAXIMO_KB = 300;

    private const FONDO_MAXIMO_KB = 1024;

    /** @var list<string> */
    private array $errores = [];

    /** @var list<string> */
    private array $avisos = [];

    /** @return array{errores: list<string>, avisos: list<string>} */
    public function validar(string $ruta): array
    {
        $this->errores = [];
        $this->avisos = [];

        $this->revisarArchivo($ruta);

        return ['errores' => $this->errores, 'avisos' => $this->avisos];
    }

    private function revisarArchivo(string $ruta): void
    {
        $kb = (int) ceil((int) filesize($ruta) / 1024);
        if ($kb > self::PESO_MAXIMO_KB) {
            $this->error('mapas.archivo.peso', ['kb' => $kb, 'maximo' => self::PESO_MAXIMO_KB]);
        }

        try {
            $datos = json_decode((string) file_get_contents($ruta), true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $datos = null;
        }

        if (! is_array($datos) || array_is_list($datos)) {
            $this->error('mapas.archivo.json');

            return;
        }

        if (! array_key_exists('formato', $datos)) {
            $this->error('mapas.archivo.falta', ['campo' => 'formato']);

            return;
        }

        if ($datos['formato'] !== Mapas::FORMATO) {
            $this->error('mapas.archivo.formato', ['formato' => json_encode($datos['formato']), 'esperado' => Mapas::FORMATO]);

            return;
        }

        array_key_exists('municipio', $datos)
            ? $this->revisarMunicipio($datos, $ruta)
            : $this->revisarDepartamento($datos, $ruta);
    }

    /** @param  array<array-key, mixed>  $datos */
    private function revisarDepartamento(array $datos, string $ruta): void
    {
        $departamento = $this->texto($datos, 'departamento');
        if ($departamento === null) {
            $this->error('mapas.archivo.falta', ['campo' => 'departamento']);

            return;
        }

        if ($this->texto($datos, 'fuente') === null) {
            $this->error('mapas.archivo.falta', ['campo' => 'fuente']);
        }

        $esperado = Mapas::archivo($departamento).'.json';
        if (basename($ruta) !== $esperado) {
            $this->error('mapas.archivo.nombre', ['esperado' => $esperado]);
        }

        /** @var list<string> $municipios */
        $municipios = Municipio::query()->where('departamento', $departamento)->orderBy('nombre')->pluck('nombre')->all();
        if ($municipios === []) {
            $this->error('mapas.archivo.departamento', ['departamento' => $departamento]);
        }

        $etiqueta = __('mapas.niveles.municipios');
        $nombres = $this->revisarZonas($datos, $etiqueta, $this->lienzo($datos, $etiqueta));

        if ($municipios === []) {
            return;
        }

        foreach (array_diff($nombres, $municipios) as $nombre) {
            $this->error('mapas.zona.no_es_municipio', ['zona' => "{$etiqueta} › {$nombre}", 'departamento' => $departamento]);
        }

        $sinZona = array_diff($municipios, $nombres);
        if ($sinZona !== []) {
            $this->avisos[] = __('mapas.archivo.municipios_sin_zona', ['departamento' => $departamento, 'lista' => implode(', ', $sinZona)]);
        }
    }

    /** @param  array<array-key, mixed>  $datos */
    private function revisarMunicipio(array $datos, string $ruta): void
    {
        $departamento = $this->texto($datos, 'departamento');
        $municipio = $this->texto($datos, 'municipio');

        if ($departamento === null || $municipio === null) {
            $this->error('mapas.archivo.falta', ['campo' => $departamento === null ? 'departamento' : 'municipio']);

            return;
        }

        if (! Municipio::query()->where('departamento', $departamento)->where('nombre', $municipio)->exists()) {
            $this->error('mapas.archivo.municipio', ['municipio' => "{$departamento}/{$municipio}"]);
        }

        $esperado = Mapas::archivo($departamento).'/'.Mapas::archivo($municipio).'.json';
        if (basename(dirname($ruta)).'/'.basename($ruta) !== $esperado) {
            $this->error('mapas.archivo.nombre', ['esperado' => $esperado]);
        }

        if (! array_key_exists('veredas', $datos) && ! array_key_exists('barrios', $datos)) {
            $this->error('mapas.archivo.sin_niveles');

            return;
        }

        foreach (['veredas', 'barrios'] as $clave) {
            if (array_key_exists($clave, $datos)) {
                $this->revisarNivel($clave, $datos[$clave], dirname($ruta));
            }
        }
    }

    private function revisarNivel(string $clave, mixed $nivel, string $carpeta): void
    {
        $etiqueta = __("mapas.niveles.{$clave}");

        if (! is_array($nivel) || array_is_list($nivel)) {
            $this->error('mapas.nivel.zonas', ['nivel' => $etiqueta]);

            return;
        }

        if ($this->texto($nivel, 'fuente') === null) {
            $this->error('mapas.nivel.falta', ['nivel' => $etiqueta, 'campo' => 'fuente']);
        }

        if (array_key_exists('nota', $nivel) && ! is_string($nivel['nota'])) {
            $this->error('mapas.nivel.texto', ['nivel' => $etiqueta, 'campo' => 'nota']);
        }

        $lienzo = $this->lienzo($nivel, $etiqueta);

        if ($clave === 'veredas') {
            if (! array_key_exists('borde', $nivel)) {
                $this->error('mapas.nivel.falta', ['nivel' => $etiqueta, 'campo' => 'borde']);
            } else {
                $this->trazado($etiqueta.' › '.__('mapas.borde'), $nivel['borde'], $lienzo);
            }

            $casco = $nivel['casco'] ?? null;
            if (! is_array($casco)) {
                $this->error('mapas.nivel.falta', ['nivel' => $etiqueta, 'campo' => 'casco']);
            } else {
                $zona = $etiqueta.' › '.__('mapas.casco');
                $this->rotulo($zona, $casco['rotulo'] ?? null, $this->trazado($zona, $casco['trazado'] ?? null, $lienzo));
            }
        }

        if ($clave === 'barrios' && array_key_exists('fondo', $nivel)) {
            $this->revisarFondo($etiqueta, $nivel['fondo'], $carpeta, $lienzo);
        }

        // Los nombres se cargan en la lista de barrios (RF-LIS-07), las veredas con "Vereda ".
        $largo = AgregarElementosRequest::LARGO_MAXIMO - ($clave === 'veredas' ? mb_strlen('Vereda ') : 0);
        $this->revisarZonas($nivel, $etiqueta, $lienzo, $largo);
    }

    /** @param  array{int, int}|null  $lienzo */
    private function revisarFondo(string $etiqueta, mixed $fondo, string $carpeta, ?array $lienzo): void
    {
        $nombre = is_string($fondo) ? $fondo : (string) json_encode($fondo);

        // Solo un nombre de archivo junto al JSON: sin carpetas ni rutas relativas.
        if (! is_string($fondo) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.(jpe?g|png|webp)$/i', $fondo) !== 1) {
            $this->error('mapas.fondo.nombre', ['nivel' => $etiqueta, 'fondo' => $nombre]);

            return;
        }

        $ruta = "{$carpeta}/{$fondo}";
        if (! is_file($ruta)) {
            $this->error('mapas.fondo.no_existe', ['nivel' => $etiqueta, 'fondo' => $fondo]);

            return;
        }

        $kb = (int) ceil((int) filesize($ruta) / 1024);
        if ($kb > self::FONDO_MAXIMO_KB) {
            $this->error('mapas.fondo.peso', ['nivel' => $etiqueta, 'kb' => $kb, 'maximo' => self::FONDO_MAXIMO_KB]);
        }

        $medidas = @getimagesize($ruta);
        if ($medidas === false) {
            $this->error('mapas.fondo.imagen', ['nivel' => $etiqueta, 'fondo' => $fondo]);

            return;
        }

        if ($lienzo !== null && [$medidas[0], $medidas[1]] !== $lienzo) {
            $this->error('mapas.fondo.medidas', [
                'nivel' => $etiqueta,
                'ancho' => $medidas[0],
                'alto' => $medidas[1],
                'lienzo_ancho' => $lienzo[0],
                'lienzo_alto' => $lienzo[1],
            ]);
        }
    }

    /**
     * Revisa cada zona y los nombres y alias repetidos del nivel; devuelve los nombres leídos.
     *
     * @param  array<array-key, mixed>  $contenedor
     * @param  array{int, int}|null  $lienzo
     * @param  int|null  $largoMaximo  largo del nombre que cabe en la lista de barrios (RF-LIS-07)
     * @return list<string>
     */
    private function revisarZonas(array $contenedor, string $etiqueta, ?array $lienzo, ?int $largoMaximo = null): array
    {
        $zonas = $contenedor['zonas'] ?? null;
        if (! is_array($zonas) || ! array_is_list($zonas) || $zonas === []) {
            $this->error('mapas.nivel.zonas', ['nivel' => $etiqueta]);

            return [];
        }

        $nombres = [];
        /** @var array<string, string> $usados nombre o alias normalizado ⇒ zona dueña */
        $usados = [];
        /** @var list<array{string, string, list<string>}> $alias */
        $alias = [];

        foreach ($zonas as $i => $zona) {
            $nombre = is_array($zona) ? $this->texto($zona, 'nombre') : null;

            if (! is_array($zona) || $nombre === null) {
                $this->error('mapas.zona.nombre', ['zona' => $etiqueta.' › '.__('mapas.zona_numero', ['numero' => $i + 1])]);

                continue;
            }

            $rotulada = "{$etiqueta} › {$nombre}";
            $clave = Mapas::normalizar($nombre);

            if ($largoMaximo !== null && mb_strlen($nombre) > $largoMaximo) {
                $this->error('mapas.zona.largo', ['zona' => $rotulada, 'maximo' => $largoMaximo]);
            }

            if (isset($usados[$clave])) {
                $this->error('mapas.zona.repetido', ['zona' => $rotulada, 'otro' => $usados[$clave]]);
            } else {
                $usados[$clave] = $nombre;
            }

            if (array_key_exists('alias', $zona)) {
                $lista = $zona['alias'];
                $validos = is_array($lista) && array_is_list($lista)
                    && array_filter($lista, fn (mixed $a): bool => ! is_string($a) || trim($a) === '') === [];

                if ($validos) {
                    /** @var list<string> $lista */
                    $alias[] = [$nombre, $rotulada, $lista];
                } else {
                    $this->error('mapas.zona.alias', ['zona' => $rotulada]);
                }
            }

            $this->rotulo($rotulada, $zona['rotulo'] ?? null, $this->trazado($rotulada, $zona['trazado'] ?? null, $lienzo));
            $nombres[] = $nombre;
        }

        // Los alias se comparan con todos los nombres del nivel, no solo con los anteriores.
        foreach ($alias as [$nombre, $rotulada, $lista]) {
            foreach ($lista as $otroNombre) {
                $clave = Mapas::normalizar($otroNombre);
                $dueno = $usados[$clave] ?? null;

                if ($dueno === null) {
                    $usados[$clave] = $nombre;
                } elseif ($dueno !== $nombre) {
                    $this->error('mapas.zona.alias_repetido', ['zona' => $rotulada, 'alias' => $otroNombre, 'otro' => $dueno]);
                }
            }
        }

        return $nombres;
    }

    /** @param  array{int, int}|null  $lienzo */
    private function trazado(string $zona, mixed $datos, ?array $lienzo): ?Trazado
    {
        if (! is_string($datos) || trim($datos) === '') {
            $this->error('mapas.trazado.falta', ['zona' => $zona]);

            return null;
        }

        try {
            $trazado = Trazado::leer($datos);
        } catch (TrazadoInvalido $e) {
            $this->error("mapas.trazado.{$e->motivo}", ['zona' => $zona, ...$e->datos]);

            return null;
        }

        if ($lienzo !== null && ! $trazado->dentroDe(...$lienzo)) {
            $this->error('mapas.trazado.fuera', ['zona' => $zona, 'ancho' => $lienzo[0], 'alto' => $lienzo[1]]);
        }

        return $trazado;
    }

    private function rotulo(string $zona, mixed $rotulo, ?Trazado $trazado): void
    {
        if (! is_array($rotulo) || ! array_is_list($rotulo) || count($rotulo) !== 2
            || ! (is_int($rotulo[0]) || is_float($rotulo[0])) || ! (is_int($rotulo[1]) || is_float($rotulo[1]))) {
            $this->error('mapas.zona.rotulo_invalido', ['zona' => $zona]);

            return;
        }

        if ($trazado !== null && ! $trazado->contiene((float) $rotulo[0], (float) $rotulo[1])) {
            $this->error('mapas.zona.rotulo', ['zona' => $zona]);
        }
    }

    /**
     * @param  array<array-key, mixed>  $contenedor
     * @return array{int, int}|null
     */
    private function lienzo(array $contenedor, string $etiqueta): ?array
    {
        $lienzo = $contenedor['lienzo'] ?? null;

        if (is_array($lienzo) && array_is_list($lienzo) && count($lienzo) === 2
            && is_int($lienzo[0]) && is_int($lienzo[1]) && $lienzo[0] > 0 && $lienzo[1] > 0) {
            return [$lienzo[0], $lienzo[1]];
        }

        $this->error('mapas.nivel.lienzo', ['nivel' => $etiqueta]);

        return null;
    }

    /** @param  array<array-key, mixed>  $contenedor */
    private function texto(array $contenedor, string $campo): ?string
    {
        $valor = $contenedor[$campo] ?? null;

        return is_string($valor) && trim($valor) !== '' ? $valor : null;
    }

    /** @param  array<string, mixed>  $datos */
    private function error(string $clave, array $datos = []): void
    {
        $this->errores[] = __($clave, $datos);
    }
}

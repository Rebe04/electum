<?php

declare(strict_types=1);

namespace App\Actions\Importacion;

use App\Exceptions\ArchivoInvalido;
use App\Models\Barrio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use App\Support\Importacion\CatalogoMunicipios;
use App\Support\Importacion\FilaImportada;
use App\Support\Importacion\LectorTabla;
use App\Support\Importacion\Revision;
use App\Support\Normalizador;
use Illuminate\Support\Str;

/**
 * Revisa un archivo de importación sin guardar nada (RF-IMP-03, RF-IMP-04): encabezados por alias,
 * validación de cada fila (solo el primer error), cédulas repetidas y clasificación frente a los
 * registros activos del líder destino (RF-IMP-05).
 */
final class RevisarArchivo
{
    /** Alias normalizados (Normalizador::encabezado) de cada campo. */
    private const array ALIAS = [
        'nombre' => ['nombre', 'nombres', 'nombre completo', 'nombres y apellidos', 'nombre y apellidos'],
        'cedula' => ['cedula', 'documento', 'cc', 'c c', 'numero de documento', 'numero de cedula', 'identificacion'],
        'telefono' => ['telefono', 'celular', 'tel', 'movil', 'numero de telefono', 'numero de celular'],
        'departamento' => ['departamento', 'depto'],
        'municipio' => ['municipio', 'municipio de votacion', 'municipio donde vota', 'municipio donde tiene inscrita la cedula', 'ciudad'],
        'puesto' => ['puesto', 'puesto de votacion', 'lugar de votacion'],
        'mesa' => ['mesa', 'mesa de votacion', 'numero de mesa'],
        'barrio' => ['barrio', 'vereda', 'barrio o vereda', 'barrio vereda', 'sector'],
    ];

    private const array OBLIGATORIAS = ['nombre', 'cedula', 'telefono', 'municipio', 'puesto', 'barrio'];

    private CatalogoMunicipios $municipios;

    /** @var array<int, array<string, array{id: int, nombre: string}>> */
    private array $puestos = [];

    /** @var array<int, array<string, array{id: int, nombre: string}>> */
    private array $barrios = [];

    public function __construct(private readonly LectorTabla $tabla) {}

    /** @throws ArchivoInvalido si el archivo no se puede leer o no tiene la forma esperada */
    public function handle(string $ruta, string $nombreArchivo, Usuario $lider): Revision
    {
        [$columnas, $filas] = $this->tabla->leer($ruta, $nombreArchivo, $this->columnas(...));
        $this->cargarCatalogos();

        $validas = [];
        $errores = [];
        $primeraFila = [];

        foreach ($filas as $numero => $valores) {
            $valor = fn (string $campo): string => isset($columnas[$campo]) ? ($valores[$columnas[$campo]] ?? '') : '';
            // En los errores, la cédula y el nombre como venían, cortos (van a la sesión y a la pantalla).
            $tal = fn (string $campo): string => mb_substr($valor($campo), 0, 120);
            $resultado = $this->validar($numero, $valor);

            // Una fila con otro error no "ocupa" la cédula.
            if (is_string($resultado)) {
                $errores[] = ['fila' => $numero, 'cedula' => $tal('cedula'), 'nombre' => $tal('nombre'), 'mensaje' => $resultado];
            } elseif (isset($primeraFila[$resultado->datos['cedula']])) {
                $errores[] = ['fila' => $numero, 'cedula' => $tal('cedula'), 'nombre' => $tal('nombre'), 'mensaje' => __('importacion.fila.cedula_repetida', [
                    'cedula' => $resultado->datos['cedula'], 'fila' => $primeraFila[$resultado->datos['cedula']],
                ])];
            } else {
                $primeraFila[$resultado->datos['cedula']] = $numero;
                $validas[] = $resultado;
            }
        }

        return $this->clasificar(count($filas), $validas, $errores, $lider);
    }

    /**
     * @param  list<string>  $encabezado
     * @return array<string, int>
     */
    private function columnas(array $encabezado): array
    {
        $columnas = [];

        foreach ($encabezado as $indice => $titulo) {
            $normalizado = Normalizador::encabezado($titulo);

            foreach (self::ALIAS as $campo => $alias) {
                if (! isset($columnas[$campo]) && in_array($normalizado, $alias, true)) {
                    $columnas[$campo] = $indice;
                }
            }
        }

        LectorTabla::exigir($columnas, self::OBLIGATORIAS);

        return $columnas;
    }

    /** Municipios (todos), y puestos y barrios activos por municipio, por nombre normalizado. */
    private function cargarCatalogos(): void
    {
        $this->municipios = new CatalogoMunicipios;

        foreach (Puesto::query()->activos()->whereNotNull('municipio_id')->get(['id', 'nombre', 'municipio_id']) as $puesto) {
            $this->puestos[(int) $puesto->municipio_id][Normalizador::encabezado($puesto->nombre)] ??= ['id' => $puesto->id, 'nombre' => $puesto->nombre];
        }

        foreach (Barrio::query()->activos()->get(['id', 'nombre', 'municipio_id']) as $barrio) {
            $this->barrios[$barrio->municipio_id][Normalizador::encabezado($barrio->nombre)] ??= ['id' => $barrio->id, 'nombre' => $barrio->nombre];
        }
    }

    /**
     * La fila lista para guardar, o el mensaje de su primer error (en el orden de RF-IMP-04).
     *
     * @param  callable(string): string  $valor
     */
    private function validar(int $numero, callable $valor): FilaImportada|string
    {
        $falta = fn (string $campo): string => __('importacion.fila.falta', ['campo' => __("importacion.campos.{$campo}")]);

        $nombre = Str::squish($valor('nombre'));
        if ($nombre === '') {
            return $falta('nombre');
        }
        if (mb_strlen($nombre) < 5 || mb_strlen($nombre) > 120) {
            return __('importacion.fila.nombre');
        }

        $cedula = Normalizador::cedula($valor('cedula'));
        if ($cedula === '') {
            return $falta('cedula');
        }
        if (! ctype_digit($cedula)) {
            return __('importacion.fila.cedula_numeros');
        }
        if (strlen($cedula) < 3 || strlen($cedula) > 11) {
            return __('importacion.fila.cedula_largo');
        }

        $telefono = Normalizador::telefono($valor('telefono'));
        if ($telefono === null) {
            return $falta('telefono');
        }
        if (! ctype_digit($telefono)) {
            return __('importacion.fila.telefono_numeros');
        }
        if (strlen($telefono) < 7 || strlen($telefono) > 10) {
            return __('importacion.fila.telefono_largo');
        }

        $escritoMunicipio = Str::squish($valor('municipio'));
        if ($escritoMunicipio === '') {
            return $falta('municipio');
        }
        $municipio = $this->municipios->buscar($escritoMunicipio, Str::squish($valor('departamento')));
        if (is_string($municipio)) {
            return $municipio;
        }

        $escritoPuesto = Str::squish($valor('puesto'));
        if ($escritoPuesto === '') {
            return $falta('puesto');
        }
        if (mb_strlen($escritoPuesto) < 2 || mb_strlen($escritoPuesto) > 120) {
            return __('importacion.fila.puesto_largo');
        }
        $lista = $this->puestos[$municipio['id']] ?? [];
        $puesto = $lista[Normalizador::encabezado($escritoPuesto)] ?? null;
        if ($lista !== [] && $puesto === null) {
            return __('importacion.fila.puesto_no_esta', ['puesto' => $escritoPuesto, 'municipio' => $municipio['nombre']]);
        }

        $mesa = Str::squish($valor('mesa'));
        if (mb_strlen($mesa) > 10) {
            return __('importacion.fila.mesa_larga');
        }

        $escritoBarrio = Str::squish($valor('barrio'));
        if ($escritoBarrio === '') {
            return $falta('barrio');
        }
        // Como el puesto: de la lista del municipio si tiene barrios y, si no, escrito.
        $barrios = $this->barrios[$municipio['id']] ?? [];
        $barrio = $barrios[Normalizador::encabezado($escritoBarrio)] ?? null;
        if ($barrios !== [] && $barrio === null) {
            return __('importacion.fila.barrio_no_esta', ['barrio' => $escritoBarrio, 'municipio' => $municipio['nombre']]);
        }
        if ($barrio === null && (mb_strlen($escritoBarrio) < 3 || mb_strlen($escritoBarrio) > 100)) {
            return __('importacion.fila.barrio_largo');
        }

        return new FilaImportada($numero, [
            'nombre_completo' => $nombre,
            'cedula' => $cedula,
            'telefono' => $telefono,
            'municipio_id' => $municipio['id'],
            'puesto_id' => $puesto['id'] ?? null,
            'puesto_texto' => $puesto === null ? $escritoPuesto : null,
            'mesa' => $mesa === '' ? null : $mesa,
            'barrio_id' => $barrio['id'] ?? null,
            'barrio_texto' => $barrio === null ? $escritoBarrio : null,
        ], $municipio['etiqueta'], $puesto['nombre'] ?? $escritoPuesto, $barrio['nombre'] ?? $escritoBarrio);
    }

    /**
     * Frente a los registros activos: ya registrados (los tiene el líder destino), duplicados (los
     * tiene otro líder) y nuevos.
     *
     * @param  list<FilaImportada>  $validas
     * @param  list<array{fila: int, cedula: string, nombre: string, mensaje: string}>  $errores
     */
    private function clasificar(int $total, array $validas, array $errores, Usuario $lider): Revision
    {
        $existentes = [];

        foreach (array_chunk(array_map(fn (FilaImportada $f): string => $f->datos['cedula'], $validas), 1000) as $cedulas) {
            foreach (Referido::query()->activos()->whereIn('cedula', $cedulas)->toBase()->get(['cedula', 'lider_id']) as $fila) {
                $cedula = (string) $fila->cedula;

                if ((int) $fila->lider_id === $lider->id) {
                    $existentes[$cedula] = 'propia';
                } else {
                    $existentes[$cedula] ??= 'otro';
                }
            }
        }

        $nuevos = $duplicados = $yaRegistrados = [];

        foreach ($validas as $fila) {
            match ($existentes[$fila->datos['cedula']] ?? null) {
                'propia' => $yaRegistrados[] = $fila,
                'otro' => $duplicados[] = $fila,
                default => $nuevos[] = $fila,
            };
        }

        return new Revision($total, $nuevos, $duplicados, $yaRegistrados, $errores);
    }
}

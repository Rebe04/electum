<?php

declare(strict_types=1);

namespace App\Actions\Listas;

use App\Exceptions\ArchivoInvalido;
use App\Models\Puesto;
use App\Support\Importacion\CatalogoMunicipios;
use App\Support\Importacion\LectorTabla;
use App\Support\Importacion\RevisionPuestos;
use App\Support\Normalizador;
use Illuminate\Support\Str;

/**
 * Revisa un archivo de puestos sin guardar nada (RF-LIS-08): la primera hoja con las columnas,
 * columnas por alias, validación de cada
 * fila (solo el primer error), puestos repetidos en el archivo y comparación con los puestos ya
 * cargados de cada municipio (activos e inactivos) por nombre normalizado.
 */
final class RevisarPuestos
{
    /**
     * Alias normalizados de cada campo, en orden de preferencia: si varias columnas corresponden al
     * mismo campo, gana la del primer alias ("Nombre puesto" sobre "Puesto", que suele ser el código).
     */
    private const array ALIAS = [
        'departamento' => ['departamento', 'depto'],
        'municipio' => ['municipio', 'ciudad'],
        'puesto' => ['puesto de votacion', 'nombre del puesto', 'nombre puesto', 'lugar de votacion', 'puesto'],
        'mesas' => ['numero de mesas', 'mesas', 'total mesas', 'total de mesas', 'cantidad de mesas', 'no mesas', 'n mesas', 'nro mesas'],
    ];

    private const array OBLIGATORIAS = ['municipio', 'puesto'];

    private const int MAXIMO_NOMBRE = 100;

    /** @var array<int, array<string, array{id: int, nombre: string, mesas: int|null}>> */
    private array $existentes = [];

    public function __construct(private readonly LectorTabla $tabla) {}

    /** @throws ArchivoInvalido si el archivo no se puede leer o no tiene la forma esperada */
    public function handle(string $ruta, string $nombreArchivo): RevisionPuestos
    {
        [$columnas, $filas] = $this->tabla->leerHojaConColumnas($ruta, $nombreArchivo, $this->columnas(...));
        // Sin municipio ni puesto no es un puesto: totales, notas al pie.
        $filas = array_filter($filas, fn (array $valores): bool => trim(($valores[$columnas['municipio']] ?? '').($valores[$columnas['puesto']] ?? '')) !== '');
        $municipios = new CatalogoMunicipios;
        $this->cargarExistentes();

        $nuevos = $actualizar = $errores = [];
        $sinCambios = 0;
        /** @var array<string, int> $primeraFila municipio|nombre normalizado => fila */
        $primeraFila = [];

        foreach ($filas as $numero => $valores) {
            $valor = fn (string $campo): string => isset($columnas[$campo]) ? ($valores[$columnas[$campo]] ?? '') : '';
            $error = fn (string $mensaje): array => [
                'fila' => $numero,
                'municipio' => mb_substr($valor('municipio'), 0, 120),
                'puesto' => mb_substr($valor('puesto'), 0, 120),
                'mensaje' => $mensaje,
            ];
            $falta = fn (string $campo): string => __('importacion.fila.falta', ['campo' => __("importacion.campos.{$campo}")]);

            $escritoMunicipio = Str::squish($valor('municipio'));
            if ($escritoMunicipio === '') {
                $errores[] = $error($falta('municipio'));

                continue;
            }
            $municipio = $municipios->buscar($escritoMunicipio, Str::squish($valor('departamento')));
            if (is_string($municipio)) {
                $errores[] = $error($municipio);

                continue;
            }

            $nombre = Str::squish($valor('puesto'));
            if ($nombre === '') {
                $errores[] = $error($falta('puesto'));

                continue;
            }
            if (mb_strlen($nombre) > self::MAXIMO_NOMBRE) {
                $errores[] = $error(__('listas.importar.puesto_largo', ['max' => self::MAXIMO_NOMBRE]));

                continue;
            }

            $mesas = $this->mesas($valor('mesas'));
            if ($mesas === false) {
                $errores[] = $error(__('listas.importar.mesas'));

                continue;
            }

            // Una fila con error no "ocupa" el puesto.
            $normalizado = Normalizador::encabezado($nombre);
            $clave = $municipio['id'].'|'.$normalizado;
            if (isset($primeraFila[$clave])) {
                $errores[] = $error(__('listas.importar.repetido', [
                    'puesto' => $nombre, 'municipio' => $municipio['nombre'], 'fila' => $primeraFila[$clave],
                ]));

                continue;
            }
            $primeraFila[$clave] = $numero;

            $existente = $this->existentes[$municipio['id']][$normalizado] ?? null;

            if ($existente === null) {
                $nuevos[] = ['fila' => $numero, 'municipio_id' => $municipio['id'], 'municipio' => $municipio['etiqueta'], 'nombre' => $nombre, 'mesas' => $mesas];
            } elseif ($mesas !== null && $mesas !== $existente['mesas']) {
                $actualizar[] = ['fila' => $numero, 'id' => $existente['id'], 'municipio' => $municipio['etiqueta'], 'nombre' => $existente['nombre'], 'antes' => $existente['mesas'], 'despues' => $mesas];
            } else {
                $sinCambios++;
            }
        }

        return new RevisionPuestos(count($filas), $nuevos, $actualizar, $sinCambios, $errores);
    }

    /**
     * @param  list<string>  $encabezado
     * @return array<string, int>
     */
    private function columnas(array $encabezado): array
    {
        $normalizados = array_map(Normalizador::encabezado(...), $encabezado);
        $columnas = [];

        foreach (self::ALIAS as $campo => $alias) {
            foreach ($alias as $nombre) {
                $indice = array_search($nombre, $normalizados, true);

                if ($indice !== false) {
                    $columnas[$campo] = $indice;

                    break;
                }
            }
        }

        LectorTabla::exigir($columnas, self::OBLIGATORIAS);

        return $columnas;
    }

    /** Puestos ya cargados (activos e inactivos) por municipio y nombre normalizado; el más antiguo si dos coinciden. */
    private function cargarExistentes(): void
    {
        foreach (Puesto::query()->whereNotNull('municipio_id')->orderBy('id')->get(['id', 'nombre', 'municipio_id', 'mesas']) as $puesto) {
            $this->existentes[(int) $puesto->municipio_id][Normalizador::encabezado($puesto->nombre)] ??= [
                'id' => $puesto->id, 'nombre' => $puesto->nombre, 'mesas' => $puesto->mesas,
            ];
        }
    }

    /** Vacía ⇒ null; un entero de 1 a 500; si no, false. */
    private function mesas(string $escrito): int|false|null
    {
        $escrito = Str::squish($escrito);

        if ($escrito === '') {
            return null;
        }

        if (! ctype_digit($escrito) || strlen($escrito) > 3) {
            return false;
        }

        $mesas = (int) $escrito;

        return $mesas >= 1 && $mesas <= 500 ? $mesas : false;
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Candidato;
use App\Models\Consulta;
use App\Models\ConsultaOpcion;
use App\Models\ConsultaPregunta;
use Illuminate\Database\Eloquent\Collection;

/**
 * Preguntas de una consulta (RF-CON-01): cómo llegan al encuestador, la plantilla al crear y cómo se
 * relaciona un envío con ellas. Un envío trae `{id de pregunta: id de opción}` o, desde un celular con
 * la versión anterior (RF-CON-12), `{clave: texto de la opción}`.
 */
final class PreguntasConsulta
{
    /** Las 5 preguntas fijas de la versión anterior. */
    public const array CLAVES = ['intencion', 'segunda', 'decision', 'problema', 'edad'];

    /** Límites de RF-CON-01. */
    public const int MAX_PREGUNTAS = 50;

    public const int MAX_OPCIONES = 50;

    /** @return list<array{id: int, texto: string, opciones: list<array{id: int, texto: string}>}> */
    public static function enCampo(Consulta $consulta): array
    {
        return array_values($consulta->preguntas->map(fn (ConsultaPregunta $p): array => [
            'id' => $p->id,
            'texto' => $p->texto,
            'opciones' => array_values($p->opciones->map(fn (ConsultaOpcion $o): array => ['id' => $o->id, 'texto' => $o->texto])->all()),
        ])->all());
    }

    /**
     * Lo que el formulario trae lleno al crear (RF-CON-01): los candidatos activos del E-14 y el resto de la plantilla.
     *
     * @return list<array{id: null, texto: string, opciones: list<string>, principal: bool}>
     */
    public static function plantilla(): array
    {
        $candidatos = Candidato::query()->activos()->pluck('nombre')->all();
        $conFijas = function (array $fijas) use ($candidatos): array {
            foreach ($fijas as $fija) {
                if (! in_array(mb_strtolower($fija), array_map(mb_strtolower(...), $candidatos), true)) {
                    $candidatos[] = $fija;
                }
            }

            return array_values($candidatos);
        };
        $texto = fn (string $clave): string => self::texto("consultas.plantilla.{$clave}");
        /** @var list<string> $decisiones */
        $decisiones = __('consultas.plantilla.decisiones');
        /** @var list<string> $problemas */
        $problemas = __('consultas.plantilla.problemas');
        /** @var list<string> $edades */
        $edades = __('consultas.plantilla.edades');

        return [
            ['id' => null, 'texto' => $texto('intencion'), 'opciones' => $conFijas([$texto('en_blanco'), $texto('no_sabe')]), 'principal' => true],
            ['id' => null, 'texto' => $texto('segunda'), 'opciones' => $conFijas([$texto('en_blanco'), $texto('ninguna')]), 'principal' => false],
            ['id' => null, 'texto' => $texto('decision'), 'opciones' => $decisiones, 'principal' => false],
            ['id' => null, 'texto' => $texto('problema'), 'opciones' => $problemas, 'principal' => false],
            ['id' => null, 'texto' => $texto('edad'), 'opciones' => $edades, 'principal' => false],
        ];
    }

    /**
     * Relaciona un envío con las preguntas actuales: una opción válida por cada una, sin faltantes ni sobrantes.
     *
     * @param  Collection<int, ConsultaPregunta>  $preguntas  con sus opciones
     * @param  array<array-key, mixed>  $respuestas
     * @return array{valores: array<int, int>, error: string|null} `valores` = opción por pregunta
     */
    public static function resolver(Collection $preguntas, array $respuestas): array
    {
        $valores = [];
        $pendientes = $respuestas;

        foreach ($preguntas as $pregunta) {
            $clave = array_key_exists((string) $pregunta->id, $pendientes) ? (string) $pregunta->id : $pregunta->clave;

            if ($clave === null || ! array_key_exists($clave, $pendientes)) {
                return ['valores' => [], 'error' => self::invalida($pregunta)];
            }

            $valor = $pendientes[$clave];
            unset($pendientes[$clave]);
            // Con la clave anterior llega el texto; con el id de la pregunta, el id de la opción.
            $opcion = $pregunta->opciones->first(fn (ConsultaOpcion $o): bool => is_scalar($valor)
                && (string) ($clave === $pregunta->clave ? $o->texto : $o->id) === (string) $valor);

            if ($opcion === null) {
                return ['valores' => [], 'error' => self::invalida($pregunta)];
            }

            $valores[$pregunta->id] = $opcion->id;
        }

        return $pendientes === []
            ? ['valores' => $valores, 'error' => null]
            : ['valores' => [], 'error' => self::texto('consultas.no_coincide')];
    }

    /**
     * Huella de las respuestas para comparar "idénticas" (RF-CON-07): por opción, en orden de pregunta.
     *
     * @param  array<int, int>  $valores  opción por pregunta
     */
    public static function firma(array $valores): string
    {
        ksort($valores);

        return md5(implode('|', $valores));
    }

    private static function invalida(ConsultaPregunta $pregunta): string
    {
        return (string) __('consultas.respuesta_invalida', ['pregunta' => $pregunta->texto]);
    }

    private static function texto(string $clave): string
    {
        $texto = __($clave);

        return is_string($texto) ? $texto : $clave;
    }
}

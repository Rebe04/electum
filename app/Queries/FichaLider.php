<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\Referido;
use App\Models\Usuario;

/**
 * Ficha de un líder o coordinador (RF-FIC-02): sus datos y lugar, el coordinador, las cifras de
 * sus registros activos y qué líderes tienen su cédula como referido activo.
 */
final class FichaLider
{
    /** @return array<string, mixed> */
    public function de(Usuario $usuario): array
    {
        $usuario->loadMissing(['municipio', 'puesto:id,nombre', 'barrio:id,nombre', 'coordinador:id,codigo,nombre']);

        $suyos = fn () => Referido::query()->activos()->where('lider_id', $usuario->id);
        $cifras = $suyos()->toBase()
            ->selectRaw('count(*) as registros, count(*) filter (where mesa is null) as sin_mesa')
            ->first();

        return [
            'id' => $usuario->id,
            'codigo' => $usuario->codigo,
            'nombre' => $usuario->nombre,
            'rol' => $usuario->rol->value,
            'rol_etiqueta' => $usuario->rol->etiqueta(),
            'telefono' => $usuario->telefono,
            'cedula' => $usuario->cedula,
            'municipio_id' => $usuario->municipio_id,
            'municipio' => $usuario->municipio?->etiqueta,
            'departamento' => $usuario->municipio?->departamento,
            'puesto_id' => $usuario->puesto_id,
            'puesto_texto' => $usuario->puesto_texto,
            'puesto' => $usuario->puesto->nombre ?? $usuario->puesto_texto,
            'mesa' => $usuario->mesa,
            'barrio_id' => $usuario->barrio_id,
            'barrio_texto' => $usuario->barrio_texto,
            'barrio' => $usuario->barrio->nombre ?? $usuario->barrio_texto,
            'tiene_foto' => $usuario->foto !== null,
            'autorizacion_datos' => $usuario->autorizacion_datos,
            'activo' => $usuario->activo,
            'ficha_actualizada' => $usuario->ficha_actualizada?->toIso8601String(),
            'ultimo_acceso' => $usuario->ultimo_acceso?->toIso8601String(),
            'creado' => $usuario->creado_en->toIso8601String(),
            'coordinador' => $usuario->coordinador?->only(['codigo', 'nombre']),
            'estadisticas' => [
                'registros' => (int) ($cifras->registros ?? 0),
                'sin_mesa' => (int) ($cifras->sin_mesa ?? 0),
                'duplicados' => $suyos()->duplicados()->count(),
                'ultimo_registro' => $suyos()->latest('creado_en')->first(['creado_en'])?->creado_en->toIso8601String(),
            ],
            'como_referido' => $usuario->cedula === null ? [] : Usuario::query()
                ->whereIn('id', Referido::query()->activos()->where('cedula', $usuario->cedula)->where('lider_id', '<>', $usuario->id)->select('lider_id'))
                ->orderByRaw('lower(codigo)')
                ->get(['codigo', 'nombre'])
                ->map(fn (Usuario $lider): array => ['codigo' => $lider->codigo, 'nombre' => $lider->nombre])
                ->all(),
        ];
    }
}

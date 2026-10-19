<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\EstadoReferido;
use App\Models\Auditoria;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;

/**
 * Auditoría de los referidos (RF-AUD-02). Las importaciones insertan en bloque y se auditan
 * con una sola fila propia (RF-IMP-06).
 */
final class ReferidoObserver
{
    public function __construct(private readonly Request $request) {}

    /** `registro` o `registro_duplicado` (otra persona activa con la misma cédula): `referido #{id}, cédula {c}`. */
    public function created(Referido $referido): void
    {
        $duplicado = Referido::query()->duplicados()->whereKey($referido->id)->exists();

        Auditoria::registrar(
            $this->usuario(),
            $duplicado ? 'registro_duplicado' : 'registro',
            "referido #{$referido->id}, cédula {$referido->cedula}",
        );
    }

    /**
     * `descarte` "`referido #{id}, cédula {c}: {motivo}`" o `restauracion` "`referido #{id}, cédula {c}`"
     * si cambió el estado; si no, `edicion` con los cambios (RF-REF-06…08).
     */
    public function updated(Referido $referido): void
    {
        if ($referido->wasChanged('estado')) {
            $descartado = $referido->estado === EstadoReferido::Descartado;
            $detalle = "referido #{$referido->id}, cédula {$referido->cedula}";

            Auditoria::registrar(
                $this->usuario(),
                $descartado ? 'descarte' : 'restauracion',
                $descartado ? "{$detalle}: {$referido->motivo_descarte}" : $detalle,
            );

            return;
        }

        Auditoria::registrar($this->usuario(), 'edicion', $this->detalleEdicion($referido));
    }

    /** `eliminacion_definitiva`: `referido #{id}, cédula {c}` (RF-REF-09). */
    public function deleted(Referido $referido): void
    {
        Auditoria::registrar($this->usuario(), 'eliminacion_definitiva', "referido #{$referido->id}, cédula {$referido->cedula}");
    }

    /**
     * "`referido #{id}: campo: antes → después; …`" en el orden de la spec (vacío ⇒ `—`), o
     * "`referido #{id}: sin cambios`". Los nombres de catálogo solo se buscan si cambió el campo.
     */
    private function detalleEdicion(Referido $referido): string
    {
        $antes = $referido->getRawOriginal();
        $despues = $referido->getAttributes();

        /** @var array<string, array{list<string>, Closure(array<string, mixed>): mixed}> $campos */
        $campos = [
            'nombre' => [['nombre_completo'], fn (array $fila): mixed => $fila['nombre_completo']],
            'cedula' => [['cedula'], fn (array $fila): mixed => $fila['cedula']],
            'telefono' => [['telefono'], fn (array $fila): mixed => $fila['telefono']],
            'municipio' => [['municipio_id'], fn (array $fila): ?string => Municipio::query()->whereKey($fila['municipio_id'])->first()?->etiqueta],
            'puesto' => [['puesto_id', 'puesto_texto'], fn (array $fila): mixed => $fila['puesto_id'] === null
                ? $fila['puesto_texto']
                : Puesto::query()->whereKey($fila['puesto_id'])->value('nombre')],
            'mesa' => [['mesa'], fn (array $fila): mixed => $fila['mesa']],
            'barrio' => [['barrio_id', 'barrio_texto'], fn (array $fila): mixed => $fila['barrio_id'] === null
                ? $fila['barrio_texto']
                : Barrio::query()->whereKey($fila['barrio_id'])->value('nombre')],
            'lider' => [['lider_id'], fn (array $fila): mixed => Usuario::query()->whereKey($fila['lider_id'])->value('codigo')],
        ];

        $cambios = [];

        foreach ($campos as $campo => [$columnas, $valor]) {
            $cambio = array_filter($columnas, fn (string $columna): bool => self::texto($antes[$columna] ?? null) !== self::texto($despues[$columna] ?? null));

            if ($cambio === []) {
                continue;
            }

            [$previo, $nuevo] = [self::texto($valor($antes)), self::texto($valor($despues))];

            if ($previo !== $nuevo) {
                $cambios[] = sprintf('%s: %s → %s', __("referidos.detalle.{$campo}"), $previo, $nuevo);
            }
        }

        return "referido #{$referido->id}: ".($cambios === [] ? __('referidos.detalle.sin_cambios') : implode('; ', $cambios));
    }

    /** Valor tal como se escribe en el detalle; vacío ⇒ `—`. */
    private static function texto(mixed $valor): string
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        return $texto === '' ? '—' : $texto;
    }

    private function usuario(): ?Usuario
    {
        $usuario = $this->request->user();

        return $usuario instanceof Usuario ? $usuario : null;
    }
}

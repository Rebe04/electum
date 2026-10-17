<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de auditoría, solo inserción (doc 04 §2.6, RN-11).
 *
 * @property int $id
 * @property CarbonImmutable $fecha
 * @property int|null $usuario_id
 * @property string $accion
 * @property string|null $detalle
 * @property string|null $ip
 */
class Auditoria extends Model
{
    public const DETALLE_MAXIMO = 2000;

    public $timestamps = false;

    protected $table = 'auditoria';

    protected $fillable = ['usuario_id', 'accion', 'detalle', 'ip'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fecha' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /** El detalle se corta a 2000 caracteres; sin IP indicada usa la de la petición (null en consola). */
    public static function registrar(?Usuario $usuario, string $accion, ?string $detalle = null, ?string $ip = null): self
    {
        return self::query()->create([
            'usuario_id' => $usuario?->id,
            'accion' => $accion,
            'detalle' => $detalle === null ? null : mb_substr($detalle, 0, self::DETALLE_MAXIMO),
            // Fuera de una petición (consola, tareas programadas) no hay IP de quien actúa.
            'ip' => $ip ?? (request()->route() === null ? null : request()->ip()),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una línea de un movimiento del almacén: un insumo y su cantidad (doc 04 §2.17).
 *
 * @property int $id
 * @property int $movimiento_id
 * @property int $insumo_id
 * @property int $cantidad
 */
class MovimientoLinea extends Model
{
    public $timestamps = false;

    protected $table = 'movimiento_lineas';

    protected $fillable = ['insumo_id', 'cantidad'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['cantidad' => 'integer'];
    }

    /** @return BelongsTo<MovimientoAlmacen, $this> */
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoAlmacen::class, 'movimiento_id');
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class);
    }
}

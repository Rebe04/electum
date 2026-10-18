<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ConsultaAsignacionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Barrio asignado a un encuestador en una consulta, con su meta (doc 04 §2.13, RF-CON-05).
 * Clave compuesta (consulta, encuestador, barrio): se reemplazan todas a la vez, nunca se editan una a una.
 *
 * @property int $consulta_id
 * @property int $encuestador_id
 * @property int $barrio_id
 * @property int $meta
 */
class ConsultaAsignacion extends Model
{
    /** @use HasFactory<ConsultaAsignacionFactory> */
    use HasFactory;

    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'consulta_asignaciones';

    protected $primaryKey = 'consulta_id';

    protected $fillable = ['consulta_id', 'encuestador_id', 'barrio_id', 'meta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['meta' => 'integer'];
    }

    /**
     * La fila se identifica por las tres columnas de la clave compuesta (al guardar, borrar o refrescar).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        foreach (['consulta_id', 'encuestador_id', 'barrio_id'] as $columna) {
            $query->where($columna, '=', $this->original[$columna] ?? $this->getAttribute($columna));
        }

        return $query;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query)
    {
        return $this->setKeysForSaveQuery($query);
    }

    /** @return BelongsTo<Consulta, $this> */
    public function consulta(): BelongsTo
    {
        return $this->belongsTo(Consulta::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function encuestador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'encuestador_id');
    }

    /** @return BelongsTo<Barrio, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Barrio::class);
    }
}

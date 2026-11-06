<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La opción que se tocó en una pregunta de una respuesta (doc 04 §2.14c). Clave compuesta
 * (respuesta, pregunta): se guardan todas al crear la respuesta y nunca se editan.
 *
 * @property int $respuesta_id
 * @property int $pregunta_id
 * @property int $opcion_id
 */
class ConsultaRespuestaValor extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'consulta_respuesta_valores';

    protected $primaryKey = 'respuesta_id';

    protected $fillable = ['respuesta_id', 'pregunta_id', 'opcion_id'];

    /** @return BelongsTo<ConsultaOpcion, $this> */
    public function opcion(): BelongsTo
    {
        return $this->belongsTo(ConsultaOpcion::class, 'opcion_id');
    }

    /** @return BelongsTo<ConsultaPregunta, $this> */
    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(ConsultaPregunta::class, 'pregunta_id');
    }
}

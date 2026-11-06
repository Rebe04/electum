<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Opción de una pregunta (doc 04 §2.14b, RF-CON-01). `de_la_campana` solo en la pregunta principal.
 *
 * @property int $id
 * @property int $pregunta_id
 * @property int $orden
 * @property string $texto
 * @property bool $de_la_campana
 */
class ConsultaOpcion extends Model
{
    public $timestamps = false;

    protected $table = 'consulta_opciones';

    protected $fillable = ['pregunta_id', 'orden', 'texto', 'de_la_campana'];

    /** @var array<string, mixed> */
    protected $attributes = ['de_la_campana' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['orden' => 'integer', 'de_la_campana' => 'boolean'];
    }

    /** @return BelongsTo<ConsultaPregunta, $this> */
    public function pregunta(): BelongsTo
    {
        return $this->belongsTo(ConsultaPregunta::class, 'pregunta_id');
    }
}

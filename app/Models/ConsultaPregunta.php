<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pregunta de una consulta (doc 04 §2.14a, RF-CON-01). `clave` solo la tienen las que vienen de las 5
 * preguntas fijas: reconoce las respuestas de los celulares con la versión anterior (RF-CON-12).
 *
 * @property int $id
 * @property int $consulta_id
 * @property int $orden
 * @property string $texto
 * @property bool $principal
 * @property string|null $clave
 */
class ConsultaPregunta extends Model
{
    public $timestamps = false;

    protected $table = 'consulta_preguntas';

    protected $fillable = ['consulta_id', 'orden', 'texto', 'principal', 'clave'];

    /** @var array<string, mixed> */
    protected $attributes = ['principal' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['orden' => 'integer', 'principal' => 'boolean'];
    }

    /** @return BelongsTo<Consulta, $this> */
    public function consulta(): BelongsTo
    {
        return $this->belongsTo(Consulta::class);
    }

    /** @return HasMany<ConsultaOpcion, $this> */
    public function opciones(): HasMany
    {
        return $this->hasMany(ConsultaOpcion::class, 'pregunta_id')->orderBy('orden')->orderBy('id');
    }
}

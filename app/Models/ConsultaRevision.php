<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoRevision;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Respuesta que el servidor no pudo contar y queda para que el administrador decida (doc 04 §2.14d,
 * RF-CON-13): anónima, como las demás (RN-19). `respuestas` guarda el envío tal como llegó.
 *
 * @property int $id
 * @property int $consulta_id
 * @property int $encuestador_id
 * @property int|null $barrio_id
 * @property array<string, string> $respuestas
 * @property string $motivo
 * @property string $cliente_id
 * @property CarbonImmutable $capturada_en
 * @property CarbonImmutable $recibida_en
 * @property EstadoRevision $estado
 * @property string|null $motivo_descarte
 * @property int|null $revisada_por
 * @property CarbonImmutable|null $revisada_en
 * @property int|null $respuesta_id
 */
class ConsultaRevision extends Model
{
    public $timestamps = false;

    protected $table = 'consulta_revisiones';

    protected $fillable = [
        'consulta_id', 'encuestador_id', 'barrio_id', 'respuestas', 'motivo', 'cliente_id', 'capturada_en', 'recibida_en',
        'estado', 'motivo_descarte', 'revisada_por', 'revisada_en', 'respuesta_id',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['estado' => 'por_revisar'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'respuestas' => 'array',
            'estado' => EstadoRevision::class,
            'capturada_en' => 'immutable_datetime',
            'recibida_en' => 'immutable_datetime',
            'revisada_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Consulta, $this> */
    public function consulta(): BelongsTo
    {
        return $this->belongsTo(Consulta::class)->withTrashed();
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

    /** @param  Builder<ConsultaRevision>  $query */
    #[Scope]
    protected function porRevisar(Builder $query): void
    {
        $query->where($this->qualifyColumn('estado'), EstadoRevision::PorRevisar);
    }
}

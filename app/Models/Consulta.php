<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoConsulta;
use Carbon\CarbonImmutable;
use Database\Factories\ConsultaFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Expression;

/**
 * Consulta de intención de voto (doc 04 §2.12, RF-CON). Uso interno (RN-19).
 *
 * @property int $id
 * @property string $nombre
 * @property list<string> $candidatos
 * @property list<string> $problemas
 * @property string|null $candidato_propio
 * @property EstadoConsulta $estado
 * @property int $creada_por
 * @property CarbonImmutable $creada_en
 * @property CarbonImmutable|null $cerrada_en
 * @property-read int $recibidas respuestas no anuladas (scope paraListado)
 * @property-read int|string|null $meta suma de las metas (scope paraListado)
 * @property-read int $encuestadores encuestadores asignados (scope paraListado)
 */
class Consulta extends Model
{
    /** @use HasFactory<ConsultaFactory> */
    use HasFactory;

    public const CREATED_AT = 'creada_en';

    public const UPDATED_AT = null;

    protected $table = 'consultas';

    protected $fillable = ['nombre', 'candidatos', 'problemas', 'candidato_propio', 'estado', 'creada_por', 'cerrada_en'];

    /** @var array<string, mixed> */
    protected $attributes = ['estado' => 'abierta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'candidatos' => 'array',
            'problemas' => 'array',
            'estado' => EstadoConsulta::class,
            'creada_en' => 'immutable_datetime',
            'cerrada_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function creadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creada_por');
    }

    /** @return HasMany<ConsultaAsignacion, $this> */
    public function asignaciones(): HasMany
    {
        return $this->hasMany(ConsultaAsignacion::class);
    }

    /** @return HasMany<ConsultaRespuesta, $this> */
    public function respuestas(): HasMany
    {
        return $this->hasMany(ConsultaRespuesta::class);
    }

    /** RF-CON-03/04: tiene respuestas, incluidas las anuladas. */
    public function tieneRespuestas(): bool
    {
        return $this->respuestas()->exists();
    }

    /** @param  Builder<Consulta>  $query */
    #[Scope]
    protected function abiertas(Builder $query): void
    {
        $query->where($this->qualifyColumn('estado'), EstadoConsulta::Abierta);
    }

    /**
     * RF-CON-02: con recibidas (no anuladas), meta total y encuestadores asignados; la más nueva primero.
     *
     * @param  Builder<Consulta>  $query
     */
    #[Scope]
    protected function paraListado(Builder $query): void
    {
        $query->withCount(['respuestas as recibidas' => fn (Builder $q) => $q->where('anulada', false)])
            ->withSum('asignaciones as meta', 'meta')
            ->withCount(['asignaciones as encuestadores' => fn (Builder $q) => $q->select(new Expression('count(distinct encuestador_id)'))])
            ->orderByDesc($this->qualifyColumn('creada_en'))
            ->orderByDesc($this->qualifyColumn('id'));
    }
}

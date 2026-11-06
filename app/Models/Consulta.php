<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoConsulta;
use App\Enums\EstadoRevision;
use Carbon\CarbonImmutable;
use Database\Factories\ConsultaFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Expression;

/**
 * Consulta interna (doc 04 §2.12, RF-CON). Uso interno (RN-19). Eliminarla solo la marca: un celular
 * puede traer respuestas guardadas sin señal (RF-CON-04).
 *
 * @property int $id
 * @property string $nombre
 * @property EstadoConsulta $estado
 * @property int $creada_por
 * @property CarbonImmutable $creada_en
 * @property CarbonImmutable|null $cerrada_en
 * @property CarbonImmutable|null $eliminada_en
 * @property-read Collection<int, ConsultaPregunta> $preguntas
 * @property-read int $recibidas respuestas no anuladas (scope paraListado)
 * @property-read int|string|null $meta suma de las metas (scope paraListado)
 * @property-read int $encuestadores encuestadores asignados (scope paraListado)
 * @property-read int $preguntas_count preguntas (scope paraListado)
 * @property-read int $por_revisar respuestas por revisar (scope paraListado)
 */
class Consulta extends Model
{
    /** @use HasFactory<ConsultaFactory> */
    use HasFactory;

    use SoftDeletes;

    public const CREATED_AT = 'creada_en';

    public const UPDATED_AT = null;

    public const DELETED_AT = 'eliminada_en';

    protected $table = 'consultas';

    protected $fillable = ['nombre', 'estado', 'creada_por', 'cerrada_en'];

    /** @var array<string, mixed> */
    protected $attributes = ['estado' => 'abierta'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoConsulta::class,
            'creada_en' => 'immutable_datetime',
            'cerrada_en' => 'immutable_datetime',
            'eliminada_en' => 'immutable_datetime',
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

    /** @return HasMany<ConsultaPregunta, $this> */
    public function preguntas(): HasMany
    {
        return $this->hasMany(ConsultaPregunta::class)->orderBy('orden')->orderBy('id');
    }

    /** @return HasMany<ConsultaRevision, $this> */
    public function revisiones(): HasMany
    {
        return $this->hasMany(ConsultaRevision::class);
    }

    /** RF-CON-03/04: tiene respuestas, incluidas las anuladas y las por revisar. */
    public function tieneRespuestas(): bool
    {
        return $this->respuestas()->exists() || $this->revisiones()->exists();
    }

    /** La pregunta principal (RF-CON-01), de las ya cargadas con sus opciones. */
    public function preguntaPrincipal(): ?ConsultaPregunta
    {
        return $this->preguntas->first(fn (ConsultaPregunta $p): bool => $p->principal);
    }

    /** La opción de la campaña (RF-CON-01), de las ya cargadas. */
    public function opcionCampana(): ?ConsultaOpcion
    {
        return $this->preguntaPrincipal()?->opciones->first(fn (ConsultaOpcion $o): bool => $o->de_la_campana);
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
            ->withCount('preguntas')
            ->withCount(['revisiones as por_revisar' => fn (Builder $q) => $q->where('estado', EstadoRevision::PorRevisar)])
            ->withCount(['asignaciones as encuestadores' => fn (Builder $q) => $q->select(new Expression('count(distinct encuestador_id)'))])
            ->orderByDesc($this->qualifyColumn('creada_en'))
            ->orderByDesc($this->qualifyColumn('id'));
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoEvento;
use App\Enums\PrioridadEvento;
use App\Enums\TipoEvento;
use Carbon\CarbonImmutable;
use Database\Factories\AgendaEventoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evento de la agenda del candidato (doc 04 §2.18, RF-AGE). No se borra: se cancela.
 *
 * @property int $id
 * @property string $titulo
 * @property TipoEvento $tipo
 * @property CarbonImmutable $inicio
 * @property CarbonImmutable|null $fin
 * @property string $lugar
 * @property string|null $objetivo
 * @property string|null $solicitante_nombre
 * @property string|null $solicitante_telefono
 * @property string|null $solicitante_organizacion
 * @property int|null $responsable_id
 * @property int|null $asistentes_estimados
 * @property int|null $asistentes_reales
 * @property EstadoEvento $estado
 * @property int $reprogramaciones
 * @property PrioridadEvento $prioridad
 * @property int $recordatorio_minutos
 * @property CarbonImmutable|null $recordatorio_enviado_en
 * @property string|null $motivo_cancelacion
 * @property string|null $nota
 * @property int $creado_por
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $actualizado_en
 */
class AgendaEvento extends Model
{
    /** @use HasFactory<AgendaEventoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** Opciones del recordatorio en minutos (RF-AGE-03); 0 = sin recordatorio. */
    public const array RECORDATORIOS = [0, 15, 30, 60, 120, 1440];

    /** Duración que se toma para los cruces cuando el evento no tiene fin (RF-AGE-03). */
    public const int MINUTOS_SIN_FIN = 60;

    protected $table = 'agenda_eventos';

    protected $fillable = [
        'titulo', 'tipo', 'inicio', 'fin', 'lugar', 'objetivo', 'solicitante_nombre', 'solicitante_telefono',
        'solicitante_organizacion', 'responsable_id', 'asistentes_estimados', 'prioridad', 'recordatorio_minutos', 'nota',
        'creado_por',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['estado' => 'programada', 'prioridad' => 'normal', 'reprogramaciones' => 0, 'recordatorio_minutos' => 30];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoEvento::class,
            'estado' => EstadoEvento::class,
            'prioridad' => PrioridadEvento::class,
            'inicio' => 'immutable_datetime',
            'fin' => 'immutable_datetime',
            'recordatorio_enviado_en' => 'immutable_datetime',
            'creado_en' => 'immutable_datetime',
            'actualizado_en' => 'immutable_datetime',
            'asistentes_estimados' => 'integer',
            'asistentes_reales' => 'integer',
            'reprogramaciones' => 'integer',
            'recordatorio_minutos' => 'integer',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'responsable_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por');
    }

    /** Fin para los cruces: el propio o una hora después del inicio. */
    public function finEfectivo(): CarbonImmutable
    {
        return $this->fin ?? $this->inicio->addMinutes(self::MINUTOS_SIN_FIN);
    }

    /**
     * Programados o reprogramados (RF-AGE-04, RF-AGE-05).
     *
     * @param  Builder<AgendaEvento>  $query
     */
    #[Scope]
    protected function pendientes(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('estado'), EstadoEvento::pendientes());
    }
}

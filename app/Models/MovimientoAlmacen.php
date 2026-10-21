<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PersonaAlmacen;
use App\Enums\TipoMovimiento;
use App\Support\FiltrosMovimientos;
use Carbon\CarbonImmutable;
use Database\Factories\MovimientoAlmacenFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entrada, entrega o devolución del almacén con sus líneas (doc 04 §2.16, RF-ALM-04…07). La
 * persona y su lugar quedan como eran en el momento del movimiento. Nunca se borra: se anula.
 *
 * @property int $id
 * @property TipoMovimiento $tipo
 * @property CarbonImmutable $fecha
 * @property string|null $acta
 * @property string|null $nota
 * @property PersonaAlmacen|null $persona_tipo
 * @property int|null $usuario_id
 * @property int|null $referido_id
 * @property string|null $cedula
 * @property string|null $nombre
 * @property string|null $telefono
 * @property int|null $municipio_id
 * @property int|null $barrio_id
 * @property string|null $barrio_texto
 * @property int $registrado_por
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $confirmado_en
 * @property CarbonImmutable|null $anulado_en
 * @property int|null $anulado_por
 * @property string|null $motivo_anulacion
 */
class MovimientoAlmacen extends Model
{
    /** @use HasFactory<MovimientoAlmacenFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $table = 'movimientos_almacen';

    protected $fillable = [
        'tipo', 'fecha', 'acta', 'nota', 'persona_tipo', 'usuario_id', 'referido_id', 'cedula', 'nombre', 'telefono',
        'municipio_id', 'barrio_id', 'barrio_texto', 'registrado_por',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
            'persona_tipo' => PersonaAlmacen::class,
            'fecha' => 'immutable_date',
            'creado_en' => 'immutable_datetime',
            'confirmado_en' => 'immutable_datetime',
            'anulado_en' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<MovimientoLinea, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(MovimientoLinea::class, 'movimiento_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    /** @return BelongsTo<Referido, $this> */
    public function referido(): BelongsTo
    {
        return $this->belongsTo(Referido::class);
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @return BelongsTo<Barrio, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Barrio::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulado_por');
    }

    public function anulado(): bool
    {
        return $this->anulado_en !== null;
    }

    /** Barrio de la lista o escrito (RF-REF-02). */
    public function barrioNombre(): ?string
    {
        return $this->barrio_id === null ? $this->barrio_texto : $this->barrio->nombre;
    }

    /**
     * RF-ALM-07: filtros de la lista y del Excel; el insumo, si alguna de sus líneas lo tiene.
     *
     * @param  Builder<MovimientoAlmacen>  $query
     */
    #[Scope]
    protected function filtrar(Builder $query, FiltrosMovimientos $filtros): void
    {
        $query
            ->when($filtros->tipo, fn (Builder $q, $tipo) => $q->where($this->qualifyColumn('tipo'), $tipo->value))
            ->when($filtros->insumo, fn (Builder $q, int $insumo) => $q->whereHas('lineas', fn (Builder $l) => $l->where('insumo_id', $insumo)))
            ->when($filtros->desde, fn (Builder $q, string $desde) => $q->where($this->qualifyColumn('fecha'), '>=', $desde))
            ->when($filtros->hasta, fn (Builder $q, string $hasta) => $q->where($this->qualifyColumn('fecha'), '<=', $hasta))
            ->when($filtros->cedula, fn (Builder $q, string $cedula) => $q->where($this->qualifyColumn('cedula'), $cedula));
    }

    /** @param  Builder<MovimientoAlmacen>  $query */
    #[Scope]
    protected function recientes(Builder $query): void
    {
        $query->orderByDesc($this->qualifyColumn('fecha'))->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * Los que cuentan: sin anular (RF-ALM-07).
     *
     * @param  Builder<MovimientoAlmacen>  $query
     */
    #[Scope]
    protected function vigentes(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('anulado_en'));
    }
}

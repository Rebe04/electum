<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\ListaObserver;
use Database\Factories\BarrioFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barrio/vereda (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
 * @property int $municipio_id
 * @property bool $activo
 * @property-read int $usos referidos activos (scope paraListas)
 */
#[ObservedBy(ListaObserver::class)]
class Barrio extends Model
{
    /** @use HasFactory<BarrioFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'barrios';

    protected $fillable = ['nombre', 'municipio_id', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @return HasMany<Referido, $this> */
    public function referidos(): HasMany
    {
        return $this->hasMany(Referido::class);
    }

    /**
     * Fichas de líderes con este barrio.
     *
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class);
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

    /**
     * Movimientos del almacén que guardaron este barrio como lugar de la persona (RF-ALM-06).
     *
     * @return HasMany<MovimientoAlmacen, $this>
     */
    public function movimientosAlmacen(): HasMany
    {
        return $this->hasMany(MovimientoAlmacen::class);
    }

    /** RF-LIS-04: lo usa algún registro, en cualquier estado (también consultas y el almacén). */
    public function enUso(): bool
    {
        return $this->referidos()->exists()
            || $this->usuarios()->exists()
            || $this->asignaciones()->exists()
            || $this->respuestas()->exists()
            || ConsultaRevision::query()->where('barrio_id', $this->id)->exists()
            || $this->movimientosAlmacen()->exists();
    }

    /**
     * RF-LIS-01: con su municipio y sus usos (referidos activos), por municipio y nombre, como los puestos.
     *
     * @param  Builder<Barrio>  $query
     */
    #[Scope]
    protected function paraListas(Builder $query): void
    {
        $query->with('municipio')
            ->withCount(['referidos as usos' => fn ($referidos) => $referidos->activos()])
            ->orderBy(Municipio::query()->select('nombre')->whereColumn('municipios.id', 'barrios.municipio_id'))
            ->orderBy('nombre');
    }

    /** @param  Builder<Barrio>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

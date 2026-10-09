<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\ListaObserver;
use Database\Factories\PuestoFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Puesto de votación (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
 * @property int|null $municipio_id
 * @property int|null $mesas
 * @property bool $activo
 * @property-read int $usos referidos activos (scope paraListas)
 * @property-read int $testigos_activos (scope paraListas)
 */
#[ObservedBy(ListaObserver::class)]
class Puesto extends Model
{
    /** @use HasFactory<PuestoFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'puestos';

    protected $fillable = ['nombre', 'municipio_id', 'mesas', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mesas' => 'integer',
            'activo' => 'boolean',
        ];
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

    /** @return HasMany<Testigo, $this> */
    public function testigos(): HasMany
    {
        return $this->hasMany(Testigo::class);
    }

    /**
     * Fichas de líderes con este puesto.
     *
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class);
    }

    /** @return HasMany<ReporteMesa, $this> */
    public function reportes(): HasMany
    {
        return $this->hasMany(ReporteMesa::class);
    }

    /** RF-LIS-04: lo usa algún registro, en cualquier estado. */
    public function enUso(): bool
    {
        return $this->referidos()->exists()
            || $this->testigos()->exists()
            || $this->usuarios()->exists()
            || $this->reportes()->exists();
    }

    /**
     * RF-LIS-01: con su municipio y sus usos (referidos y testigos activos), por municipio y nombre.
     *
     * @param  Builder<Puesto>  $query
     */
    #[Scope]
    protected function paraListas(Builder $query): void
    {
        $query->with('municipio')
            ->withCount([
                'referidos as usos' => fn ($referidos) => $referidos->activos(),
                'testigos as testigos_activos' => fn ($testigos) => $testigos->activos(),
            ])
            ->orderBy(Municipio::query()->select('nombre')->whereColumn('municipios.id', 'puestos.municipio_id'))
            ->orderBy('nombre');
    }

    /** @param  Builder<Puesto>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

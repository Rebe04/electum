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
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Barrio/vereda (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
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

    protected $fillable = ['nombre', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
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

    /** RF-LIS-04: lo usa algún registro, en cualquier estado (también asignaciones y respuestas de consultas). */
    public function enUso(): bool
    {
        return $this->referidos()->exists()
            || $this->usuarios()->exists()
            || $this->asignaciones()->exists()
            || $this->respuestas()->exists();
    }

    /**
     * RF-LIS-01: con sus usos (referidos activos), por nombre.
     *
     * @param  Builder<Barrio>  $query
     */
    #[Scope]
    protected function paraListas(Builder $query): void
    {
        $query->withCount(['referidos as usos' => fn ($referidos) => $referidos->activos()])->orderBy('nombre');
    }

    /** @param  Builder<Barrio>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

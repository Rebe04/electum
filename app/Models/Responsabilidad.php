<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\ListaObserver;
use Database\Factories\ResponsabilidadFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Responsabilidad de testigo (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
 * @property bool $activo
 * @property-read int $testigos_activos (scope paraListas)
 */
#[ObservedBy(ListaObserver::class)]
class Responsabilidad extends Model
{
    /** @use HasFactory<ResponsabilidadFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'responsabilidades';

    protected $fillable = ['nombre', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** @return HasMany<Testigo, $this> */
    public function testigos(): HasMany
    {
        return $this->hasMany(Testigo::class);
    }

    /** RF-LIS-04: la tiene asignada algún testigo, activo o retirado. */
    public function enUso(): bool
    {
        return $this->testigos()->exists();
    }

    /**
     * RF-LIS-01: con sus testigos activos, por nombre.
     *
     * @param  Builder<Responsabilidad>  $query
     */
    #[Scope]
    protected function paraListas(Builder $query): void
    {
        $query->withCount(['testigos as testigos_activos' => fn ($testigos) => $testigos->activos()])->orderBy('nombre');
    }

    /** @param  Builder<Responsabilidad>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

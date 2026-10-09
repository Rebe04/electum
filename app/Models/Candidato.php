<?php

declare(strict_types=1);

namespace App\Models;

use App\Observers\CandidatoObserver;
use Database\Factories\CandidatoFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Candidato o lista del formulario E-14 (doc 04 §2.8).
 *
 * @property int $id
 * @property string $nombre
 * @property int $orden
 * @property bool $activo
 * @property-read int $usos votos registrados (scope paraListas)
 */
#[ObservedBy(CandidatoObserver::class)]
class Candidato extends Model
{
    /** @use HasFactory<CandidatoFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'candidatos';

    protected $fillable = ['nombre', 'orden', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /** @return HasMany<ReporteVoto, $this> */
    public function votos(): HasMany
    {
        return $this->hasMany(ReporteVoto::class);
    }

    /** RF-LIS-06: ya tiene votos reportados. */
    public function enUso(): bool
    {
        return $this->votos()->exists();
    }

    /**
     * RF-LIS-06 (admin): todos, con sus votos registrados, en el orden del tarjetón.
     *
     * @param  Builder<Candidato>  $query
     */
    #[Scope]
    protected function paraListas(Builder $query): void
    {
        $query->withCount('votos as usos')->orderBy('orden')->orderBy('id');
    }

    /**
     * Activos en el orden del tarjetón.
     *
     * @param  Builder<Candidato>  $query
     */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true)
            ->orderBy($this->qualifyColumn('orden'))
            ->orderBy($this->qualifyColumn('id'));
    }
}

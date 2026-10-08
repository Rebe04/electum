<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CandidatoFactory;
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
 */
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

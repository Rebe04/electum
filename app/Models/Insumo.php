<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\InsumoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Insumo de la bodega (doc 04 §2.15, RF-ALM-03): solo cantidades. La existencia la cambian solo
 * los movimientos (RF-ALM-02).
 *
 * @property int $id
 * @property string $nombre
 * @property string $unidad
 * @property int $existencia
 * @property int $minimo_alerta
 * @property bool $activo
 * @property CarbonImmutable $creado_en
 */
class Insumo extends Model
{
    /** @use HasFactory<InsumoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $table = 'insumos';

    protected $fillable = ['nombre', 'unidad', 'minimo_alerta', 'activo'];

    /** @var array<string, mixed> */
    protected $attributes = ['unidad' => 'unidades', 'existencia' => 0, 'minimo_alerta' => 0, 'activo' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'existencia' => 'integer',
            'minimo_alerta' => 'integer',
            'activo' => 'boolean',
            'creado_en' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<MovimientoLinea, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(MovimientoLinea::class);
    }

    /** RF-ALM-02: "Agotado". */
    public function agotado(): bool
    {
        return $this->existencia === 0;
    }

    /** RF-ALM-02: "Por agotarse" cuenta los agotados y los que tienen el mínimo o menos. */
    public function porAgotarse(): bool
    {
        return $this->existencia <= $this->minimo_alerta;
    }

    /** @param  Builder<Insumo>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }

    /** @param  Builder<Insumo>  $query */
    #[Scope]
    protected function alfabetico(Builder $query): void
    {
        $query->orderByRaw('lower(insumos.nombre)')->orderBy('insumos.id');
    }
}

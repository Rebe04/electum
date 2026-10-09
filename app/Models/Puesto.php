<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PuestoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Puesto de votación (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
 * @property int|null $municipio_id
 * @property int|null $mesas
 * @property bool $activo
 */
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

    /** @param  Builder<Puesto>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

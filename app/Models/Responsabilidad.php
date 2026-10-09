<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ResponsabilidadFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Responsabilidad de testigo (doc 04 §2.4).
 *
 * @property int $id
 * @property string $nombre
 * @property bool $activo
 */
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

    /** @param  Builder<Responsabilidad>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

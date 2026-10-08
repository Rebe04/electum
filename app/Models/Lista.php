<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TipoLista;
use Database\Factories\ListaFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Catálogo: puestos de votación, barrios/veredas y responsabilidades de testigos (doc 04 §2.4).
 *
 * @property int $id
 * @property TipoLista $tipo
 * @property string $nombre
 * @property int|null $municipio_id
 * @property int|null $mesas
 * @property bool $activo
 */
class Lista extends Model
{
    /** @use HasFactory<ListaFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'listas';

    protected $fillable = ['tipo', 'nombre', 'municipio_id', 'mesas', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoLista::class,
            'mesas' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @param  Builder<Lista>  $query */
    #[Scope]
    protected function puestos(Builder $query): void
    {
        $query->where($this->qualifyColumn('tipo'), TipoLista::Puesto->value);
    }

    /** @param  Builder<Lista>  $query */
    #[Scope]
    protected function barrios(Builder $query): void
    {
        $query->where($this->qualifyColumn('tipo'), TipoLista::Barrio->value);
    }

    /** @param  Builder<Lista>  $query */
    #[Scope]
    protected function responsabilidades(Builder $query): void
    {
        $query->where($this->qualifyColumn('tipo'), TipoLista::Responsabilidad->value);
    }

    /** @param  Builder<Lista>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Colacion;
use Database\Factories\MunicipioFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Municipio de Colombia (doc 04 §2.1). Semilla: database/data/municipios.json.
 *
 * @property int $id
 * @property string $departamento
 * @property string $nombre
 * @property-read string $etiqueta
 */
class Municipio extends Model
{
    /** @use HasFactory<MunicipioFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'municipios';

    protected $fillable = ['departamento', 'nombre'];

    /** @return HasMany<Puesto, $this> */
    public function puestos(): HasMany
    {
        return $this->hasMany(Puesto::class);
    }

    /**
     * "{nombre} ({departamento})".
     *
     * @return Attribute<non-falsy-string, never>
     */
    protected function etiqueta(): Attribute
    {
        return Attribute::get(fn (): string => sprintf('%s (%s)', $this->nombre, $this->departamento));
    }

    /**
     * Departamento y nombre en orden alfabético español (RF-REF-11).
     *
     * @param  Builder<Municipio>  $query
     */
    #[Scope]
    protected function alfabetico(Builder $query): void
    {
        $query->orderByRaw(Colacion::es('departamento'))->orderByRaw(Colacion::es('nombre'));
    }
}

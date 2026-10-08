<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TipoLista;
use Database\Factories\MunicipioFactory;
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

    /** @return HasMany<Lista, $this> */
    public function puestos(): HasMany
    {
        return $this->hasMany(Lista::class)->where('tipo', TipoLista::Puesto->value);
    }

    /**
     * "{nombre} ({departamento})" — lugar.js:24.
     *
     * @return Attribute<non-falsy-string, never>
     */
    protected function etiqueta(): Attribute
    {
        return Attribute::get(fn (): string => sprintf('%s (%s)', $this->nombre, $this->departamento));
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Rol;
use App\Support\MesasParser;
use Carbon\CarbonImmutable;
use Database\Factories\TestigoFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Testigo electoral (doc 04 §2.7).
 *
 * @property int $id
 * @property string $nombre_completo
 * @property string $cedula
 * @property string $telefono
 * @property string|null $correo
 * @property int $puesto_id
 * @property string|null $mesas
 * @property int $responsabilidad_id
 * @property string|null $observaciones
 * @property int $registrado_por
 * @property bool $activo
 * @property int|null $usuario_id
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $actualizado_en
 * @property int|null $actualizado_por
 * @property-read list<int> $mesas_lista
 */
class Testigo extends Model
{
    /** @use HasFactory<TestigoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $table = 'testigos';

    protected $fillable = [
        'nombre_completo', 'cedula', 'telefono', 'correo', 'puesto_id', 'mesas', 'responsabilidad_id',
        'observaciones', 'registrado_por', 'activo', 'usuario_id', 'actualizado_en', 'actualizado_por',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'creado_en' => 'immutable_datetime',
            'actualizado_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Lista, $this> */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Lista::class, 'puesto_id');
    }

    /** @return BelongsTo<Lista, $this> */
    public function responsabilidad(): BelongsTo
    {
        return $this->belongsTo(Lista::class, 'responsabilidad_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** @return HasMany<ReporteMesa, $this> */
    public function reportes(): HasMany
    {
        return $this->hasMany(ReporteMesa::class);
    }

    /**
     * "1, 2, 5" → [1, 2, 5]
     *
     * @return Attribute<list<int>, never>
     */
    protected function mesasLista(): Attribute
    {
        return Attribute::get(fn (): array => MesasParser::leer($this->mesas));
    }

    /**
     * RN-04 (testigos.js:12): admin todos; los demás, los testigos que registraron.
     *
     * @param  Builder<Testigo>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        if ($quien->rol !== Rol::Admin) {
            $query->where($this->qualifyColumn('registrado_por'), $quien->id);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Normalizador;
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
 * @property list<int>|null $mesas
 * @property int $responsabilidad_id
 * @property string|null $observaciones
 * @property int $registrado_por
 * @property bool $activo
 * @property int|null $usuario_id
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $actualizado_en
 * @property int|null $actualizado_por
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
            'mesas' => 'array',
            'activo' => 'boolean',
            'creado_en' => 'immutable_datetime',
            'actualizado_en' => 'immutable_datetime',
        ];
    }

    /**
     * Cédula sin separadores ni ceros a la izquierda (RN-06).
     *
     * @return Attribute<string, string>
     */
    protected function cedula(): Attribute
    {
        return Attribute::set(fn (mixed $valor): string => Normalizador::cedula($valor));
    }

    /**
     * Teléfono sin indicativo ni separadores (RN-07).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function telefono(): Attribute
    {
        return Attribute::set(fn (mixed $valor): ?string => Normalizador::telefono($valor));
    }

    /** @return BelongsTo<Puesto, $this> */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    /** @return BelongsTo<Responsabilidad, $this> */
    public function responsabilidad(): BelongsTo
    {
        return $this->belongsTo(Responsabilidad::class);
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

    /** @param  Builder<Testigo>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }

    /**
     * RN-04: admin (y el candidato, RN-23) todos; los demás, los testigos que registraron.
     *
     * @param  Builder<Testigo>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        if (! $quien->rol->veTodo()) {
            $query->where($this->qualifyColumn('registrado_por'), $quien->id);
        }
    }
}

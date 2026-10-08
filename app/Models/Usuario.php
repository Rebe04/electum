<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Rol;
use Carbon\CarbonImmutable;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Cuenta de acceso (admin, coordinador, líder o testigo) con la ficha del líder (doc 04 §2.2).
 *
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property string $usuario
 * @property string|null $telefono
 * @property string $password
 * @property Rol $rol
 * @property int|null $coordinador_id
 * @property bool $activo
 * @property bool $cambiar_clave
 * @property int $intentos_fallidos
 * @property CarbonImmutable|null $bloqueado_hasta
 * @property CarbonImmutable|null $ultimo_acceso
 * @property string|null $cedula
 * @property int|null $municipio_id
 * @property int|null $puesto_id
 * @property string|null $puesto_texto
 * @property string|null $mesa
 * @property int|null $barrio_id
 * @property string|null $foto
 * @property bool $autorizacion_datos
 * @property CarbonImmutable|null $ficha_actualizada
 * @property CarbonImmutable $creado_en
 */
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $table = 'usuarios';

    protected $fillable = [
        'codigo', 'nombre', 'usuario', 'telefono', 'password', 'rol', 'coordinador_id', 'activo',
        'cambiar_clave', 'intentos_fallidos', 'bloqueado_hasta', 'ultimo_acceso',
        'cedula', 'municipio_id', 'puesto_id', 'puesto_texto', 'mesa', 'barrio_id', 'foto',
        'autorizacion_datos', 'ficha_actualizada',
    ];

    protected $hidden = ['password'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'rol' => Rol::class,
            'activo' => 'boolean',
            'cambiar_clave' => 'boolean',
            'intentos_fallidos' => 'integer',
            'bloqueado_hasta' => 'immutable_datetime',
            'ultimo_acceso' => 'immutable_datetime',
            'autorizacion_datos' => 'boolean',
            'ficha_actualizada' => 'immutable_datetime',
            'creado_en' => 'immutable_datetime',
        ];
    }

    /** No hay "recordarme" (doc 04 §2.2). */
    public function getRememberTokenName(): string
    {
        return '';
    }

    /** @return BelongsTo<Usuario, $this> */
    public function coordinador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'coordinador_id');
    }

    /** @return HasMany<Usuario, $this> */
    public function lideres(): HasMany
    {
        return $this->hasMany(Usuario::class, 'coordinador_id');
    }

    /** @return HasMany<Referido, $this> */
    public function referidos(): HasMany
    {
        return $this->hasMany(Referido::class, 'lider_id');
    }

    /** @return HasOne<Testigo, $this> */
    public function testigo(): HasOne
    {
        return $this->hasOne(Testigo::class, 'usuario_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @return BelongsTo<Lista, $this> */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Lista::class, 'puesto_id');
    }

    /** @return BelongsTo<Lista, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Lista::class, 'barrio_id');
    }

    public function esSupervisor(): bool
    {
        return $this->rol->esSupervisor();
    }

    /** ¿Este usuario está en el alcance de $quien? (RN-03, alcance.js:27 usuarioEnAlcance). */
    public function enAlcanceDe(Usuario $quien): bool
    {
        return match ($quien->rol) {
            Rol::Admin => true,
            Rol::Coordinador => $this->id === $quien->id || $this->coordinador_id === $quien->id,
            default => $this->id === $quien->id,
        };
    }

    /**
     * RN-03 (alcance.js:21): admin todos; coordinador él y sus líderes; los demás solo él.
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        match ($quien->rol) {
            Rol::Admin => null,
            Rol::Coordinador => $query->where(fn (Builder $q) => $q
                ->where($this->qualifyColumn('id'), $quien->id)
                ->orWhere($this->qualifyColumn('coordinador_id'), $quien->id)),
            default => $query->where($this->qualifyColumn('id'), $quien->id),
        };
    }

    /** @param  Builder<Usuario>  $query */
    #[Scope]
    protected function deRol(Builder $query, Rol $rol): void
    {
        $query->where($this->qualifyColumn('rol'), $rol->value);
    }

    /** @param  Builder<Usuario>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('activo'), true);
    }

    /**
     * Búsqueda por nombre de usuario sin distinguir mayúsculas (COLLATE NOCASE del legado).
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function porUsuario(Builder $query, string $usuario): void
    {
        $query->whereRaw('lower(usuarios.usuario) = lower(?)', [trim($usuario)]);
    }
}

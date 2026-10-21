<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Rol;
use App\Support\Busqueda;
use App\Support\Normalizador;
use Carbon\CarbonImmutable;
use Database\Factories\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

/**
 * Cuenta de acceso (admin, coordinador, líder o testigo) con la ficha del líder (doc 04 §2.2).
 *
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property string $usuario
 * @property string|null $telefono
 * @property string|null $correo
 * @property bool $recibir_recordatorios
 * @property string $password
 * @property Rol $rol
 * @property int|null $coordinador_id
 * @property bool $activo
 * @property bool $cambiar_clave
 * @property bool $soporte
 * @property CarbonImmutable|null $ultimo_acceso
 * @property string|null $cedula
 * @property int|null $municipio_id
 * @property int|null $puesto_id
 * @property string|null $puesto_texto
 * @property string|null $mesa
 * @property int|null $barrio_id
 * @property string|null $barrio_texto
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
        'codigo', 'nombre', 'usuario', 'telefono', 'correo', 'recibir_recordatorios', 'password', 'rol', 'coordinador_id', 'activo',
        'cambiar_clave', 'ultimo_acceso',
        'cedula', 'municipio_id', 'puesto_id', 'puesto_texto', 'mesa', 'barrio_id', 'barrio_texto', 'foto',
        'autorizacion_datos', 'ficha_actualizada',
    ];

    protected $hidden = ['password'];

    /** @var array<string, mixed> */
    protected $attributes = ['recibir_recordatorios' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'rol' => Rol::class,
            'activo' => 'boolean',
            'cambiar_clave' => 'boolean',
            'soporte' => 'boolean',
            'recibir_recordatorios' => 'boolean',
            'ultimo_acceso' => 'immutable_datetime',
            'autorizacion_datos' => 'boolean',
            'ficha_actualizada' => 'immutable_datetime',
            'creado_en' => 'immutable_datetime',
        ];
    }

    /**
     * Cédula sin separadores ni ceros a la izquierda; vacía ⇒ null (RN-06).
     *
     * @return Attribute<string|null, string|null>
     */
    protected function cedula(): Attribute
    {
        return Attribute::set(fn (mixed $valor): ?string => ($cedula = Normalizador::cedula($valor)) === '' ? null : $cedula);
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

    /**
     * Código en mayúsculas y sin espacios en los bordes (RF-USU-01).
     *
     * @return Attribute<string, string>
     */
    protected function codigo(): Attribute
    {
        return Attribute::set(fn (mixed $valor): string => Str::upper(trim(Normalizador::cadena($valor))));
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

    /**
     * Barrios asignados al encuestador en las consultas (RF-CON-05).
     *
     * @return HasMany<ConsultaAsignacion, $this>
     */
    public function asignacionesConsulta(): HasMany
    {
        return $this->hasMany(ConsultaAsignacion::class, 'encuestador_id');
    }

    /**
     * Respuestas de consultas que registró el encuestador (RF-CON-12).
     *
     * @return HasMany<ConsultaRespuesta, $this>
     */
    public function respuestasConsulta(): HasMany
    {
        return $this->hasMany(ConsultaRespuesta::class, 'encuestador_id');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }

    /** @return BelongsTo<Puesto, $this> */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class);
    }

    /**
     * RF-USU-02: un líder o coordinador sin alguno de los datos obligatorios de la ficha (los de
     * carga masiva y los anteriores a 2026-10-19). El admin, el encuestador y el almacenista no tienen ficha.
     */
    public function tieneFichaPendiente(): bool
    {
        return in_array($this->rol, [Rol::Lider, Rol::Coordinador], true)
            && ($this->cedula === null || $this->telefono === null || $this->municipio_id === null || $this->mesa === null
                || ($this->barrio_id === null && $this->barrio_texto === null));
    }

    /** @return BelongsTo<Barrio, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Barrio::class);
    }

    public function esSupervisor(): bool
    {
        return $this->rol->esSupervisor();
    }

    /** ¿Este usuario está en el alcance de $quien? (RN-03). */
    public function enAlcanceDe(Usuario $quien): bool
    {
        return match ($quien->rol) {
            Rol::Admin => true,
            Rol::Coordinador => $this->id === $quien->id || $this->coordinador_id === $quien->id,
            default => $this->id === $quien->id,
        };
    }

    /**
     * RN-03: admin todos; coordinador él y sus líderes; los demás solo él.
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        match ($quien->rol) {
            Rol::Admin, Rol::Candidato => null,
            Rol::Coordinador => $query->where(fn (Builder $q) => $q
                ->where($this->qualifyColumn('id'), $quien->id)
                ->orWhere($this->qualifyColumn('coordinador_id'), $quien->id)),
            default => $query->where($this->qualifyColumn('id'), $quien->id),
        };
    }

    /**
     * RF-USU-02: usuarios que se listan en Usuarios ("Mis líderes" para el coordinador; nunca testigos
     * ni el usuario de soporte, RN-20), con el
     * coordinador, los referidos activos y los líderes asignados (también los inactivos), por rol y código.
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function paraListado(Builder $query, Usuario $quien): void
    {
        $query->visiblePara($quien)
            ->where($this->qualifyColumn('rol'), '!=', Rol::Testigo->value)
            ->where($this->qualifyColumn('soporte'), false)
            ->when($quien->rol === Rol::Coordinador, fn (Builder $q) => $q->whereKeyNot($quien->id))
            ->with('coordinador:id,codigo,nombre')
            ->withCount([
                'referidos as registros' => fn ($referidos) => $referidos->activos(),
                'lideres as lideres_asignados',
            ])
            ->orderByRaw("case usuarios.rol when 'admin' then 0 when 'coordinador' then 1 when 'lider' then 2 when 'encuestador' then 3 when 'almacenista' then 4 when 'coordinador_agenda' then 5 else 6 end")
            ->orderByRaw('lower(usuarios.codigo)');
    }

    /**
     * Filtros del listado de usuarios (admin, RF-USU-02). `coordinador = 'ninguno'`: líderes sin coordinador.
     *
     * @param  Builder<Usuario>  $query
     * @param  int|'ninguno'|null  $coordinador
     */
    #[Scope]
    protected function filtrar(Builder $query, string $q = '', ?Rol $rol = null, int|string|null $coordinador = null, bool $activo = false, bool $pendientes = false): void
    {
        $query
            ->when($pendientes, fn (Builder $b) => $b->conFichaPendiente())
            ->when($q !== '', fn (Builder $b) => $b->whereAny(
                [$this->qualifyColumn('codigo'), $this->qualifyColumn('nombre'), $this->qualifyColumn('usuario')],
                'ilike',
                Busqueda::contiene($q),
            ))
            ->when($rol !== null, fn (Builder $b) => $b->where($this->qualifyColumn('rol'), $rol?->value))
            ->when($coordinador === 'ninguno', fn (Builder $b) => $b
                ->where($this->qualifyColumn('rol'), Rol::Lider->value)
                ->whereNull($this->qualifyColumn('coordinador_id')))
            ->when(is_int($coordinador), fn (Builder $b) => $b->where($this->qualifyColumn('coordinador_id'), $coordinador))
            ->when($activo, fn (Builder $b) => $b->where($this->qualifyColumn('activo'), true));
    }

    /**
     * RF-USU-02: líderes y coordinadores a los que les falta algún dato obligatorio de la ficha
     * (RF-FIC-03); ver tieneFichaPendiente().
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function conFichaPendiente(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('rol'), [Rol::Lider->value, Rol::Coordinador->value])
            ->where(fn (Builder $falta) => $falta
                ->whereNull($this->qualifyColumn('cedula'))
                ->orWhereNull($this->qualifyColumn('telefono'))
                ->orWhereNull($this->qualifyColumn('municipio_id'))
                ->orWhereNull($this->qualifyColumn('mesa'))
                ->orWhere(fn (Builder $sinBarrio) => $sinBarrio
                    ->whereNull($this->qualifyColumn('barrio_id'))
                    ->whereNull($this->qualifyColumn('barrio_texto'))));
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
     * Búsqueda por nombre de usuario sin distinguir mayúsculas. El texto se normaliza en PHP
     * (Normalizador::usuario), igual que las claves del limitador de ingreso.
     *
     * @param  Builder<Usuario>  $query
     */
    #[Scope]
    protected function porUsuario(Builder $query, string $usuario): void
    {
        $query->whereRaw('lower(usuarios.usuario) = ?', [Normalizador::usuario($usuario)]);
    }
}

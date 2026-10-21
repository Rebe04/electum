<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EstadoReferido;
use App\Enums\Rol;
use App\Observers\ReferidoObserver;
use App\Support\Busqueda;
use App\Support\FiltrosRegistros;
use App\Support\Normalizador;
use Carbon\CarbonImmutable;
use Database\Factories\ReferidoFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Persona referenciada por un líder (doc 04 §2.5).
 *
 * @property int $id
 * @property string $nombre_completo
 * @property string $cedula
 * @property string $telefono
 * @property int $municipio_id
 * @property int|null $puesto_id
 * @property string|null $puesto_texto
 * @property string|null $mesa
 * @property int|null $barrio_id
 * @property string|null $barrio_texto
 * @property int $lider_id
 * @property int $registrado_por
 * @property bool $autorizacion_datos
 * @property EstadoReferido $estado
 * @property string|null $motivo_descarte
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $actualizado_en
 * @property int|null $actualizado_por
 * @property-read string|null $puesto_nombre
 * @property-read string|null $barrio_nombre
 * @property-read string|null $municipio_nombre
 * @property-read int|null $otros
 */
#[ObservedBy(ReferidoObserver::class)]
class Referido extends Model
{
    /** @use HasFactory<ReferidoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    // actualizado_en lo llenan las acciones que cambian el registro (editar, descartar, restaurar, resolver un cruce).
    public const UPDATED_AT = null;

    protected $table = 'referidos';

    protected $fillable = [
        'nombre_completo', 'cedula', 'telefono', 'municipio_id', 'puesto_id', 'puesto_texto', 'mesa',
        'barrio_id', 'barrio_texto', 'lider_id', 'registrado_por', 'autorizacion_datos', 'estado', 'motivo_descarte',
        'actualizado_en', 'actualizado_por',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'autorizacion_datos' => 'boolean',
            'estado' => EstadoReferido::class,
            'creado_en' => 'immutable_datetime',
            'actualizado_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function lider(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'lider_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'actualizado_por');
    }

    /** @return BelongsTo<Municipio, $this> */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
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

    /** @return BelongsTo<Barrio, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Barrio::class);
    }

    /**
     * COALESCE(p.nombre, r.puesto_texto).
     *
     * @return Attribute<string|null, never>
     */
    protected function puestoNombre(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->puesto->nombre ?? $this->puesto_texto);
    }

    /**
     * COALESCE(b.nombre, r.barrio_texto).
     *
     * @return Attribute<string|null, never>
     */
    protected function barrioNombre(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->barrio->nombre ?? $this->barrio_texto);
    }

    /**
     * "{nombre} ({departamento})".
     *
     * @return Attribute<non-falsy-string|null, never>
     */
    protected function municipioNombre(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->municipio?->etiqueta);
    }

    /**
     * RN-02: admin todo; coordinador lo de él y sus líderes; líder solo lo suyo.
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        $lider = $this->qualifyColumn('lider_id');

        match ($quien->rol) {
            // El candidato ve toda la campaña, como el administrador (RN-23).
            Rol::Admin, Rol::Candidato => null,
            Rol::Coordinador => $query->whereIn($lider, Usuario::query()
                ->select('id')
                ->where('id', $quien->id)
                ->orWhere('coordinador_id', $quien->id)),
            default => $query->where($lider, $quien->id),
        };
    }

    /** @param  Builder<Referido>  $query */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where($this->qualifyColumn('estado'), EstadoReferido::Activo->value);
    }

    /** @param  Builder<Referido>  $query */
    #[Scope]
    protected function sinMesa(Builder $query): void
    {
        // La base no admite una mesa vacía (referidos_mesa_no_vacia).
        $query->whereNull($this->qualifyColumn('mesa'));
    }

    /**
     * Otro líder tiene activa a la misma persona (misma cédula).
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function duplicados(Builder $query): void
    {
        $tabla = $this->getTable();

        $query->whereExists(fn ($q) => $q->selectRaw('1')
            ->from("{$tabla} as r2")
            ->whereColumn('r2.cedula', "{$tabla}.cedula")
            ->where('r2.estado', EstadoReferido::Activo->value)
            ->whereColumn('r2.lider_id', '<>', "{$tabla}.lider_id"));
    }

    /**
     * RF-REF-12: registro activo cuyo teléfono tiene otra persona activa (de cualquier líder). Un
     * descartado nunca lleva la marca, así que el filtro tampoco lo trae.
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function telefonoRepetido(Builder $query): void
    {
        $query->where($this->qualifyColumn('estado'), EstadoReferido::Activo->value)
            ->whereExists($this->otroConElTelefono());
    }

    /**
     * `telefono_repetido` (RF-REF-12): true si otra persona activa tiene su teléfono, null si no.
     * Quien la usa la ignora en un registro descartado.
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function conTelefonoRepetido(Builder $query): void
    {
        $query->addSelect(['telefono_repetido' => $this->otroConElTelefono()->limit(1)]);
    }

    /** Subconsulta de telefonoRepetido(): otro registro activo con el teléfono y otra cédula. */
    private function otroConElTelefono(): QueryBuilder
    {
        $tabla = $this->getTable();

        return DB::table("{$tabla} as r3")->selectRaw('true')
            ->whereColumn('r3.telefono', "{$tabla}.telefono")
            ->whereColumn('r3.cedula', '<>', "{$tabla}.cedula")
            ->where('r3.estado', EstadoReferido::Activo->value);
    }

    /**
     * Filtros del listado (RF-REF-05); el alcance (RN-02) se aplica aparte con visiblePara.
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function filtrar(Builder $query, FiltrosRegistros $filtros): void
    {
        $query
            ->when($filtros->q !== '', fn (Builder $q) => $this->buscar($q, $filtros->q))
            ->when($filtros->municipio, fn (Builder $q, int $id) => $q->where($this->qualifyColumn('municipio_id'), $id))
            ->when($filtros->barrio, fn (Builder $q, int $id) => $q->where($this->qualifyColumn('barrio_id'), $id))
            ->when($filtros->puesto, fn (Builder $q, int $id) => $q->where($this->qualifyColumn('puesto_id'), $id))
            ->when($filtros->sinMesa, fn (Builder $q) => $q->sinMesa())
            ->when($filtros->duplicados, fn (Builder $q) => $q->duplicados())
            ->when($filtros->telefonoRepetido, fn (Builder $q) => $q->telefonoRepetido())
            ->when($filtros->lider, fn (Builder $q, int $id) => $q->where($this->qualifyColumn('lider_id'), $id))
            ->when($filtros->coordinador, fn (Builder $q, int $id) => $q->whereIn($this->qualifyColumn('lider_id'), Usuario::query()
                ->select('id')
                ->where('id', $id)
                ->orWhere('coordinador_id', $id)))
            ->when($filtros->estado !== 'todos', fn (Builder $q) => $q->where($this->qualifyColumn('estado'), $filtros->estado));
    }

    /**
     * Nombre, cédula o teléfono que contienen el texto (`%` y `_` literales). La cédula y el
     * teléfono solo guardan dígitos: un texto que, sin separadores, tiene otro carácter solo puede
     * estar en el nombre. Con solo dígitos se une una subconsulta por columna para que cada una
     * use su índice de trigramas (con un OR, PostgreSQL recorre la tabla entera).
     *
     * @param  Builder<Referido>  $query
     */
    private function buscar(Builder $query, string $texto): void
    {
        // "1.234.567" o "+57 300 123 4567": sin separadores son solo dígitos y se buscan como
        // cédula y teléfono normalizados (RN-06, RN-07).
        $digitos = (string) preg_replace('/[\s.,()+-]/u', '', $texto);

        if (! ctype_digit($digitos)) {
            $query->where($this->qualifyColumn('nombre_completo'), 'ilike', Busqueda::contiene($texto));

            return;
        }

        $porColumna = fn (string $columna, string $valor) => DB::table($this->getTable())->select('id')
            ->where($columna, 'ilike', Busqueda::contiene($valor));

        $query->whereIn($this->qualifyColumn('id'), $porColumna('nombre_completo', $texto)
            ->union($porColumna('cedula', Normalizador::cedula($digitos)))
            ->union($porColumna('telefono', Normalizador::telefono($digitos) ?? $digitos)));
    }

    /**
     * `otros`: cuántos registros activos de otros líderes tienen la misma cédula (RF-REF-05).
     *
     * @param  Builder<Referido>  $query
     */
    #[Scope]
    protected function conOtros(Builder $query): void
    {
        $tabla = $this->getTable();

        $query->addSelect(['otros' => DB::table("{$tabla} as r2")
            ->selectRaw('count(*)')
            ->whereColumn('r2.cedula', "{$tabla}.cedula")
            ->where('r2.estado', EstadoReferido::Activo->value)
            ->whereColumn('r2.lider_id', '<>', "{$tabla}.lider_id")]);
    }
}

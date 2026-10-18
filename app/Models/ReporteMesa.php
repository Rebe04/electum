<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Rol;
use App\Support\AlertasE14;
use App\Support\FechaLocal;
use Carbon\CarbonImmutable;
use Database\Factories\ReporteMesaFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reporte del formulario E-14 de una mesa (doc 04 §2.9).
 *
 * @property int $id
 * @property int $testigo_id
 * @property int $puesto_id
 * @property int $mesa
 * @property int|null $sufragantes
 * @property int $votos_urna
 * @property int $blanco
 * @property int $nulos
 * @property int $no_marcados
 * @property string|null $observaciones
 * @property string $foto
 * @property string|null $cliente_id
 * @property int $enviado_por
 * @property CarbonImmutable $creado_en
 * @property CarbonImmutable|null $actualizado_en
 */
class ReporteMesa extends Model
{
    /** @use HasFactory<ReporteMesaFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    protected $table = 'reportes_mesa';

    /** Milisegundos: definen el reporte "principal" de una mesa. */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = [
        'testigo_id', 'puesto_id', 'mesa', 'sufragantes', 'votos_urna', 'blanco', 'nulos', 'no_marcados',
        'observaciones', 'foto', 'cliente_id', 'enviado_por', 'actualizado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'mesa' => 'integer',
            'sufragantes' => 'integer',
            'votos_urna' => 'integer',
            'blanco' => 'integer',
            'nulos' => 'integer',
            'no_marcados' => 'integer',
            'creado_en' => 'immutable_datetime',
            'actualizado_en' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Testigo, $this> */
    public function testigo(): BelongsTo
    {
        return $this->belongsTo(Testigo::class);
    }

    /** @return BelongsTo<Puesto, $this> */
    public function puesto(): BelongsTo
    {
        return $this->belongsTo(Puesto::class, 'puesto_id');
    }

    /** @return HasMany<ReporteVoto, $this> */
    public function votos(): HasMany
    {
        return $this->hasMany(ReporteVoto::class, 'reporte_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function enviadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'enviado_por');
    }

    /** Última modificación: la de la última corrección o, si nunca se corrigió, la del envío (RF-DIA-07). */
    public function hora(): CarbonImmutable
    {
        return $this->actualizado_en ?? $this->creado_en;
    }

    /** La hora en la zona de la campaña, ISO 8601 con su desfase (p. ej. 2026-10-25T08:05:00-05:00). */
    public function horaLocal(): string
    {
        return $this->hora()->setTimezone(FechaLocal::zona())->toIso8601String();
    }

    /**
     * Alertas (a) y (b) de RF-DIA-06, con los votos por candidato del reporte.
     *
     * @return list<string>
     */
    public function alertas(): array
    {
        return AlertasE14::de(
            $this->votos_urna,
            $this->sufragantes,
            $this->votos->map(fn (ReporteVoto $v): int => $v->votos)->all(),
            $this->blanco,
            $this->nulos,
            $this->no_marcados,
        );
    }

    /**
     * Mismo alcance que los testigos (RN-04).
     *
     * @param  Builder<ReporteMesa>  $query
     */
    #[Scope]
    protected function visiblePara(Builder $query, Usuario $quien): void
    {
        if ($quien->rol !== Rol::Admin) {
            $query->whereHas('testigo', fn (Builder $q) => $q->where('registrado_por', $quien->id));
        }
    }
}

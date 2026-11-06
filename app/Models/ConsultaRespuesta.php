<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\FechaLocal;
use App\Support\PreguntasConsulta;
use Carbon\CarbonImmutable;
use Database\Factories\ConsultaRespuestaFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Respuesta anónima de una consulta (doc 04 §2.14, RN-19): sin nombre, cédula, teléfono,
 * dirección ni ubicación de quien responde.
 *
 * @property int $id
 * @property int $consulta_id
 * @property int $encuestador_id
 * @property int $barrio_id
 * @property string $firma huella de sus respuestas, para comparar "idénticas" (RF-CON-07)
 * @property string $cliente_id
 * @property CarbonImmutable $capturada_en
 * @property CarbonImmutable $recibida_en
 * @property bool $anulada
 * @property string|null $motivo_anulacion
 * @property int|null $anulada_por
 */
class ConsultaRespuesta extends Model
{
    /** @use HasFactory<ConsultaRespuestaFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'consulta_respuestas';

    protected $fillable = [
        'consulta_id', 'encuestador_id', 'barrio_id', 'firma', 'cliente_id', 'capturada_en', 'recibida_en', 'anulada', 'motivo_anulacion', 'anulada_por',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['anulada' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capturada_en' => 'immutable_datetime',
            'recibida_en' => 'immutable_datetime',
            'anulada' => 'boolean',
        ];
    }

    /**
     * Crea la respuesta con la opción de cada pregunta (RF-CON-12, RF-CON-13).
     *
     * @param  array<string, mixed>  $datos
     * @param  array<int, int>  $valores  opción por pregunta
     */
    public static function conValores(array $datos, array $valores): self
    {
        return DB::transaction(function () use ($datos, $valores): self {
            $respuesta = self::query()->create([...$datos, 'firma' => PreguntasConsulta::firma($valores)]);
            $filas = [];

            foreach ($valores as $pregunta => $opcion) {
                $filas[] = ['respuesta_id' => $respuesta->id, 'pregunta_id' => $pregunta, 'opcion_id' => $opcion];
            }

            DB::table('consulta_respuesta_valores')->insert($filas);

            return $respuesta;
        });
    }

    /** @return HasMany<ConsultaRespuestaValor, $this> */
    public function valores(): HasMany
    {
        return $this->hasMany(ConsultaRespuestaValor::class, 'respuesta_id');
    }

    /** @return BelongsTo<Consulta, $this> */
    public function consulta(): BelongsTo
    {
        return $this->belongsTo(Consulta::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function encuestador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'encuestador_id');
    }

    /** @return BelongsTo<Barrio, $this> */
    public function barrio(): BelongsTo
    {
        return $this->belongsTo(Barrio::class);
    }

    /** @return BelongsTo<Usuario, $this> */
    public function anuladaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulada_por');
    }

    /**
     * Las que cuentan en resultados y avance (RF-CON-06/08): no anuladas.
     *
     * @param  Builder<ConsultaRespuesta>  $query
     */
    #[Scope]
    protected function validas(Builder $query): void
    {
        $query->where($this->qualifyColumn('anulada'), false);
    }

    /**
     * RF-CON-08: fecha local de captura entre "desde" y "hasta" (AAAA-MM-DD, ambas incluidas).
     * Compara con los límites del día local pasados a UTC para que sirva el índice.
     *
     * @param  Builder<ConsultaRespuesta>  $query
     */
    #[Scope]
    protected function entreFechas(Builder $query, ?string $desde, ?string $hasta): void
    {
        $columna = $this->qualifyColumn('capturada_en');

        if ($desde !== null) {
            $query->where($columna, '>=', CarbonImmutable::parse($desde, FechaLocal::zona())->startOfDay()->utc());
        }

        if ($hasta !== null) {
            $query->where($columna, '<', CarbonImmutable::parse($hasta, FechaLocal::zona())->addDay()->startOfDay()->utc());
        }
    }
}

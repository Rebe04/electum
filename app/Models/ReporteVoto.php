<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Votos de un candidato en un reporte E-14 (doc 04 §2.10). Llave compuesta (reporte_id, candidato_id).
 *
 * @property int $reporte_id
 * @property int $candidato_id
 * @property int $votos
 */
class ReporteVoto extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'reporte_votos';

    protected $primaryKey = null;

    protected $fillable = ['reporte_id', 'candidato_id', 'votos'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['votos' => 'integer'];
    }

    /** @return BelongsTo<ReporteMesa, $this> */
    public function reporte(): BelongsTo
    {
        return $this->belongsTo(ReporteMesa::class, 'reporte_id');
    }

    /** @return BelongsTo<Candidato, $this> */
    public function candidato(): BelongsTo
    {
        return $this->belongsTo(Candidato::class);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DecisionVoto;
use App\Enums\RangoEdad;
use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaRespuesta;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ConsultaRespuesta> */
class ConsultaRespuestaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'consulta_id' => Consulta::factory(),
            'encuestador_id' => Usuario::factory()->encuestador(),
            'barrio_id' => Barrio::factory(),
            'intencion' => 'Ana Gómez',
            'segunda' => 'Ninguna',
            'decision' => DecisionVoto::TotalmenteDecidido,
            'problema' => 'Empleo',
            'edad' => RangoEdad::De30A44,
            'cliente_id' => (string) Str::uuid(),
            'capturada_en' => now(),
            'recibida_en' => now(),
        ];
    }

    public function anulada(string $motivo = 'Consultas inventadas'): static
    {
        return $this->state(fn () => [
            'anulada' => true,
            'motivo_anulacion' => $motivo,
            'anulada_por' => Usuario::factory()->admin(),
        ]);
    }
}

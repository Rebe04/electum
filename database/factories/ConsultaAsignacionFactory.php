<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Barrio;
use App\Models\Consulta;
use App\Models\ConsultaAsignacion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ConsultaAsignacion> */
class ConsultaAsignacionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'consulta_id' => Consulta::factory(),
            'encuestador_id' => Usuario::factory()->encuestador(),
            'barrio_id' => Barrio::factory(),
            'meta' => 30,
        ];
    }
}

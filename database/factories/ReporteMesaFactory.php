<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ReporteMesa;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ReporteMesa> */
class ReporteMesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'testigo_id' => Testigo::factory()->conMesas('1'),
            'puesto_id' => fn (array $atributos) => Testigo::query()->whereKey($atributos['testigo_id'])->value('puesto_id'),
            'mesa' => 1,
            'sufragantes' => 300,
            'votos_urna' => 280,
            'blanco' => 5,
            'nulos' => 3,
            'no_marcados' => 2,
            'observaciones' => null,
            'foto' => 'e14/'.bin2hex(random_bytes(16)).'.jpg',
            'cliente_id' => null,
            'enviado_por' => Usuario::factory()->testigo(),
        ];
    }
}

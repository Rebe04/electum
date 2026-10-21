<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TipoMovimiento;
use App\Models\MovimientoAlmacen;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Movimiento sin líneas ni efecto en la existencia: las pruebas de las reglas usan las acciones.
 *
 * @extends Factory<MovimientoAlmacen>
 */
class MovimientoAlmacenFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tipo' => TipoMovimiento::Entrada,
            'fecha' => now()->toDateString(),
            'registrado_por' => Usuario::factory()->almacenista(),
        ];
    }
}

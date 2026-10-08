<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Lista;
use App\Models\Testigo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Testigo> */
class TestigoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre_completo' => fake()->name(),
            'cedula' => fake()->unique()->numerify('1#########'),
            'telefono' => fake()->numerify('3#########'),
            'correo' => null,
            'puesto_id' => Lista::factory()->puesto(),
            'mesas' => null,
            'responsabilidad_id' => Lista::factory()->responsabilidad(),
            'observaciones' => null,
            'registrado_por' => Usuario::factory()->coordinador(),
            'activo' => true,
            'usuario_id' => null,
        ];
    }

    public function conMesas(string $mesas): static
    {
        return $this->state(fn () => ['mesas' => $mesas]);
    }

    public function registradoPor(Usuario $usuario): static
    {
        return $this->state(fn () => ['registrado_por' => $usuario->id]);
    }

    public function conAcceso(): static
    {
        return $this->state(fn (array $atributos) => [
            'usuario_id' => Usuario::factory()->testigo()->state(['nombre' => $atributos['nombre_completo']]),
        ]);
    }
}

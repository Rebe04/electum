<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Puesto;
use App\Models\Responsabilidad;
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
            'puesto_id' => Puesto::factory(),
            'mesas' => null,
            'responsabilidad_id' => Responsabilidad::factory(),
            'observaciones' => null,
            'registrado_por' => Usuario::factory()->coordinador(),
            'activo' => true,
            'usuario_id' => null,
        ];
    }

    /** @param  list<int>  $mesas */
    public function conMesas(array $mesas): static
    {
        return $this->state(fn () => ['mesas' => $mesas]);
    }

    public function retirado(): static
    {
        return $this->state(fn () => ['activo' => false]);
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

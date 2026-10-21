<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Insumo;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Insumo> */
class InsumoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->randomElement(['Afiches', 'Pendones', 'Gorras', 'Camisetas', 'Volantes', 'Calcomanías', 'Banderas', 'Manillas']).' '.fake()->unique()->numberBetween(1, 9999),
            'unidad' => 'unidades',
            'minimo_alerta' => 0,
            'activo' => true,
        ];
    }

    /** Con existencia ya en bodega (sin movimiento: solo para pruebas que no la cuentan). */
    public function conExistencia(int $existencia): static
    {
        return $this->afterCreating(function (Insumo $insumo) use ($existencia): void {
            $insumo->forceFill(['existencia' => $existencia])->save();
        });
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}

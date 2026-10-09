<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EstadoReferido;
use App\Models\Barrio;
use App\Models\Municipio;
use App\Models\Puesto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Referido> */
class ReferidoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre_completo' => fake()->name(),
            'cedula' => fake()->unique()->numerify('1#########'),
            'telefono' => fake()->numerify('3#########'),
            'municipio_id' => Municipio::factory(),
            'puesto_id' => fn (array $atributos) => Puesto::factory()->create(['municipio_id' => $atributos['municipio_id']]),
            'puesto_texto' => null,
            'mesa' => (string) fake()->numberBetween(1, 10),
            'barrio_id' => Barrio::factory(),
            'lider_id' => Usuario::factory()->lider(),
            'registrado_por' => fn (array $atributos) => $atributos['lider_id'],
            'autorizacion_datos' => true,
            'estado' => EstadoReferido::Activo,
        ];
    }

    public function de(Usuario $lider): static
    {
        return $this->state(fn () => ['lider_id' => $lider->id, 'registrado_por' => $lider->id]);
    }

    public function sinMesa(): static
    {
        return $this->state(fn () => ['mesa' => null]);
    }

    public function conPuestoEscrito(string $puesto = 'Escuela rural'): static
    {
        return $this->state(fn () => ['puesto_id' => null, 'puesto_texto' => $puesto]);
    }

    public function descartado(string $motivo = 'Prueba'): static
    {
        return $this->state(fn () => ['estado' => EstadoReferido::Descartado, 'motivo_descarte' => $motivo]);
    }
}

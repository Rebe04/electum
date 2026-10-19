<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Barrio;
use App\Models\Municipio;
use App\Support\MunicipioPredeterminado;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Barrio> */
class BarrioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Barrio '.fake()->unique()->lastName(),
            'municipio_id' => fn (): int => self::predeterminado(),
            'activo' => true,
        ];
    }

    /** Barrio de otro municipio. */
    public function de(Municipio $municipio): static
    {
        return $this->state(fn () => ['municipio_id' => $municipio->id]);
    }

    /**
     * El municipio de la campaña (RN-13), creado si la prueba no sembró los municipios: así un
     * referido del municipio predeterminado puede usar el barrio.
     */
    private static function predeterminado(): int
    {
        [$departamento, $nombre] = array_map('trim', explode('/', MunicipioPredeterminado::valor()));

        return Municipio::query()->firstOrCreate(['departamento' => $departamento, 'nombre' => $nombre])->id;
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Municipio;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Municipio> */
class MunicipioFactory extends Factory
{
    /** Municipios que las pruebas crean por su nombre (sanMartin(), granada()…): nunca al azar. */
    private const array RESERVADOS = ['San Martín', 'Granada', 'Cubarral', 'La Uribe'];

    public function definition(): array
    {
        return [
            'departamento' => 'Meta',
            'nombre' => fn (array $atributos): string => self::nombreLibre((string) $atributos['departamento']),
        ];
    }

    /**
     * Un nombre de ciudad libre: Faker (es_ES) también da "San Martín" o "Granada", que las pruebas
     * crean a propósito, y el choque con el índice único rompía pruebas al azar.
     */
    private static function nombreLibre(string $departamento): string
    {
        do {
            $nombre = fake()->unique()->city();
        } while (
            in_array($nombre, self::RESERVADOS, true)
            || Municipio::query()->where('departamento', $departamento)->where('nombre', $nombre)->exists()
        );

        return $nombre;
    }
}

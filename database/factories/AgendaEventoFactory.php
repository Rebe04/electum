<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\EstadoEvento;
use App\Enums\TipoEvento;
use App\Models\AgendaEvento;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AgendaEvento> */
class AgendaEventoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'titulo' => 'Reunión con la JAC '.fake()->lastName(),
            'tipo' => TipoEvento::Reunion,
            'inicio' => now()->addDays(2)->setTime(18, 0),
            'fin' => null,
            'lugar' => 'Salón comunal',
            'creado_por' => Usuario::factory()->coordinadorAgenda(),
        ];
    }

    public function realizado(int $asistentes = 20): static
    {
        return $this->state(fn () => ['inicio' => now()->subDay()])->afterCreating(function (AgendaEvento $evento) use ($asistentes): void {
            $evento->forceFill(['estado' => EstadoEvento::Realizada, 'asistentes_reales' => $asistentes])->save();
        });
    }

    public function cancelado(string $motivo = 'Lluvia'): static
    {
        return $this->afterCreating(function (AgendaEvento $evento) use ($motivo): void {
            $evento->forceFill(['estado' => EstadoEvento::Cancelada, 'motivo_cancelacion' => $motivo])->save();
        });
    }
}

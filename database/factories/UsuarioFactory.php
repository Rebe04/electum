<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\Usuario;
use Closure;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<Usuario> */
class UsuarioFactory extends Factory
{
    /** Clave de prueba de todas las cuentas creadas por la factory. */
    public const CLAVE = 'Clave12345';

    private static ?string $hash = null;

    /** @var array<string, int> */
    private static array $consecutivos = [];

    public function definition(): array
    {
        return [
            ...$this->conCodigo(Rol::Lider),
            'nombre' => fake()->name(),
            'telefono' => fake()->numerify('3#########'),
            'password' => self::$hash ??= Hash::make(self::CLAVE),
            'rol' => Rol::Lider,
            'activo' => true,
            'cambiar_clave' => false,
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['rol' => Rol::Admin, ...$this->conCodigo(Rol::Admin)]);
    }

    public function coordinador(): static
    {
        return $this->state(fn () => ['rol' => Rol::Coordinador, ...$this->conCodigo(Rol::Coordinador)]);
    }

    public function lider(?Usuario $coordinador = null): static
    {
        return $this->state(fn () => [
            'rol' => Rol::Lider,
            'coordinador_id' => $coordinador?->id,
            ...$this->conCodigo(Rol::Lider),
        ]);
    }

    public function testigo(): static
    {
        return $this->state(fn () => ['rol' => Rol::Testigo, ...$this->conCodigo(Rol::Testigo)]);
    }

    public function encuestador(): static
    {
        return $this->state(fn () => ['rol' => Rol::Encuestador, ...$this->conCodigo(Rol::Encuestador)]);
    }

    public function almacenista(): static
    {
        return $this->state(fn () => ['rol' => Rol::Almacenista, ...$this->conCodigo(Rol::Almacenista)]);
    }

    public function coordinadorAgenda(): static
    {
        return $this->state(fn () => ['rol' => Rol::CoordinadorAgenda, ...$this->conCodigo(Rol::CoordinadorAgenda)]);
    }

    public function candidato(): static
    {
        return $this->state(fn () => ['rol' => Rol::Candidato, ...$this->conCodigo(Rol::Candidato)]);
    }

    /** Usuario de soporte (RN-20): administrador único y oculto. */
    public function soporte(): static
    {
        return $this->state(fn () => ['rol' => Rol::Admin, 'soporte' => true, 'codigo' => 'SOPORTE', 'usuario' => 'soporte', 'nombre' => 'Soporte']);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }

    public function conClaveTemporal(): static
    {
        return $this->state(fn () => ['cambiar_clave' => true]);
    }

    /**
     * Código consecutivo por prefijo ("L-001"…); el usuario de ingreso es el mismo código.
     *
     * @return array{codigo: string, usuario: Closure(array<string, mixed>): string}
     */
    private function conCodigo(Rol $rol): array
    {
        $numero = self::$consecutivos[$rol->prefijo()] = (self::$consecutivos[$rol->prefijo()] ?? 0) + 1;
        $codigo = sprintf('%s-%03d', $rol->prefijo(), $numero);

        // El usuario sigue al código aunque la prueba fije otro código (como en un alta real).
        return ['codigo' => $codigo, 'usuario' => fn (array $atributos): string => (string) $atributos['codigo']];
    }
}

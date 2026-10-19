<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Filtros del listado de registros (RF-REF-05) tomados de la URL. Un valor que no corresponde
 * (no es un entero positivo, no es una opción o no aplica al rol) se ignora.
 */
final readonly class FiltrosRegistros
{
    public const array ESTADOS = ['activo', 'descartado', 'todos'];

    /** Claves que forman la consulta del listado (y la página). */
    public const array CLAVES = ['q', 'municipio', 'barrio', 'puesto', 'sin_mesa', 'duplicados', 'telefono_repetido', 'lider', 'estado', 'coordinador', 'pagina'];

    public function __construct(
        public string $q = '',
        public ?int $municipio = null,
        public ?int $barrio = null,
        public ?int $puesto = null,
        public bool $sinMesa = false,
        public bool $duplicados = false,
        public ?int $lider = null,
        public string $estado = 'activo',
        public ?int $coordinador = null,
        public ?int $pagina = null,
        /** RF-REF-12: solo supervisores. */
        public bool $telefonoRepetido = false,
    ) {}

    public static function desde(Request $request, Usuario $quien): self
    {
        $supervisor = $quien->rol->esSupervisor();
        $estado = self::texto($request, 'estado');

        return new self(
            // Como el sistema base: la búsqueda se corta a 60 caracteres.
            q: str(self::texto($request, 'q'))->squish()->limit(60, '')->toString(),
            municipio: self::entero($request, 'municipio'),
            barrio: self::entero($request, 'barrio'),
            puesto: self::entero($request, 'puesto'),
            sinMesa: self::texto($request, 'sin_mesa') === '1',
            duplicados: self::texto($request, 'duplicados') === '1',
            lider: $supervisor ? self::entero($request, 'lider') : null,
            estado: $supervisor && in_array($estado, self::ESTADOS, true) ? $estado : 'activo',
            coordinador: $quien->rol === Rol::Admin ? self::entero($request, 'coordinador') : null,
            pagina: self::entero($request, 'pagina'),
            telefonoRepetido: $supervisor && self::texto($request, 'telefono_repetido') === '1',
        );
    }

    /**
     * Para la página (sin la paginación).
     *
     * @return array{q: string, municipio: int|null, barrio: int|null, puesto: int|null, sin_mesa: bool, duplicados: bool, telefono_repetido: bool, lider: int|null, estado: string, coordinador: int|null}
     */
    public function toArray(): array
    {
        return [
            'q' => $this->q,
            'municipio' => $this->municipio,
            'barrio' => $this->barrio,
            'puesto' => $this->puesto,
            'sin_mesa' => $this->sinMesa,
            'duplicados' => $this->duplicados,
            'telefono_repetido' => $this->telefonoRepetido,
            'lider' => $this->lider,
            'estado' => $this->estado,
            'coordinador' => $this->coordinador,
        ];
    }

    /**
     * Solo lo que difiere de lo predeterminado, como va en la URL (se guarda en la sesión).
     *
     * @return array<string, int|string>
     */
    public function consulta(): array
    {
        return array_filter([
            'q' => $this->q,
            'municipio' => $this->municipio,
            'barrio' => $this->barrio,
            'puesto' => $this->puesto,
            'sin_mesa' => $this->sinMesa ? 1 : null,
            'duplicados' => $this->duplicados ? 1 : null,
            'telefono_repetido' => $this->telefonoRepetido ? 1 : null,
            'lider' => $this->lider,
            'estado' => $this->estado === 'activo' ? null : $this->estado,
            'coordinador' => $this->coordinador,
            'pagina' => $this->pagina,
        ], fn (int|string|null $valor): bool => $valor !== null && $valor !== '');
    }

    /** Los mismos filtros en otra página (la primera no va en la URL). */
    public function conPagina(int $pagina): self
    {
        return new self(
            q: $this->q,
            municipio: $this->municipio,
            barrio: $this->barrio,
            puesto: $this->puesto,
            sinMesa: $this->sinMesa,
            duplicados: $this->duplicados,
            lider: $this->lider,
            estado: $this->estado,
            coordinador: $this->coordinador,
            pagina: $pagina > 1 ? $pagina : null,
            telefonoRepetido: $this->telefonoRepetido,
        );
    }

    private static function texto(Request $request, string $clave): string
    {
        $valor = $request->query($clave);

        return is_string($valor) ? $valor : '';
    }

    private static function entero(Request $request, string $clave): ?int
    {
        $valor = filter_var(self::texto($request, $clave), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $valor === false ? null : $valor;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions\Fichas;

use App\Enums\Rol;
use App\Events\ExportacionGenerada;
use App\Models\Usuario;
use App\Support\Excel\Columna;
use App\Support\Excel\Hoja;
use App\Support\Excel\LibroExcel;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fichas del equipo a Excel (RF-FIC-05): los roles con ficha del alcance RN-03, sin el coordinador
 * que exporta ni el soporte; por rol (líder, coordinador, agenda, almacén, encuestas) y código. Se
 * audita al terminar la descarga.
 */
final class ExportarFichas
{
    public const string ARCHIVO = 'equipo.xlsx';

    public function __construct(private readonly LibroExcel $libro) {}

    public function handle(Usuario $quien): StreamedResponse
    {
        $usuarios = Usuario::query()->visiblePara($quien)
            ->whereIn('rol', array_map(fn (Rol $rol): string => $rol->value, Rol::conFicha()))
            ->where('soporte', false)
            ->whereKeyNot($quien->id)
            ->with(['municipio', 'puesto:id,nombre', 'barrio:id,nombre', 'coordinador:id,codigo,nombre'])
            ->withCount(['referidos as registros' => fn ($q) => $q->activos()])
            ->orderByRaw("case rol when 'lider' then 0 when 'coordinador' then 1 when 'coordinador_agenda' then 2 when 'almacenista' then 3 else 4 end")
            ->orderByRaw('lower(codigo)');

        $columna = fn (string $clave, float $ancho, bool $numero = false) => new Columna(__("usuarios.ficha.columnas.{$clave}"), $ancho, $numero);
        $filas = (function () use ($usuarios): Generator {
            foreach ($usuarios->lazy(200) as $u) {
                yield [
                    $u->codigo, $u->nombre, $u->rol->etiqueta(), $u->cedula, $u->telefono,
                    $u->municipio?->departamento, $u->municipio?->nombre, $u->puesto->nombre ?? $u->puesto_texto, $u->mesa, $u->barrio->nombre ?? $u->barrio_texto,
                    $u->coordinador === null ? null : "{$u->coordinador->codigo} - {$u->coordinador->nombre}",
                    (int) $u->getAttribute('registros'),
                    __($u->foto === null ? 'usuarios.ficha.no' : 'usuarios.ficha.si'),
                    __($u->activo ? 'informes.activo' : 'informes.inactivo'),
                ];
            }
        })();

        return $this->libro->descargar(self::ARCHIVO, [new Hoja(__('usuarios.ficha.hoja'), [
            $columna('codigo', 12), $columna('nombre', 28), $columna('rol', 14), $columna('cedula', 14), $columna('telefono', 14),
            $columna('departamento', 16), $columna('municipio', 22), $columna('puesto', 30), $columna('mesa', 8), $columna('barrio', 24),
            $columna('coordinador', 30), $columna('registros', 11, true), $columna('foto', 8), $columna('estado', 10),
        ], $filas, __('usuarios.ficha.titulo_excel', ['campana' => config('app.name')]))], fn (int $n) => ExportacionGenerada::dispatch($quien, __('usuarios.ficha.exportacion', ['n' => $n])));
    }
}

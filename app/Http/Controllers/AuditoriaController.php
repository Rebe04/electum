<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AuditoriaController extends Controller
{
    private const int POR_PAGINA = 100;

    /**
     * RF-AUD-01: lo registrado, del más reciente al más antiguo, 100 por página, con filtros por
     * usuario y acción. Las listas de los filtros traen solo lo que existe (sin el soporte).
     */
    public function index(Request $request): Response|RedirectResponse
    {
        $catalogo = (array) __('auditoria.acciones');
        $usuario = filter_var($request->query('usuario'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
        $accion = is_string($request->query('accion')) && isset($catalogo[$request->query('accion')]) ? $request->query('accion') : null;
        $filtros = ['usuario' => $usuario, 'accion' => $accion];

        $filas = Auditoria::query()
            ->with('usuario:id,codigo,nombre')
            ->when($usuario, fn (Builder $q, int $id) => $q->where('usuario_id', $id))
            ->when($accion, fn (Builder $q, string $a) => $q->where('accion', $a))
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, pageName: 'pagina')
            ->withQueryString()
            ->through(fn (Auditoria $fila): array => [
                'id' => $fila->id,
                'fecha' => $fila->fecha->toIso8601String(),
                'usuario' => $fila->usuario?->only(['codigo', 'nombre']),
                'accion' => $fila->accion,
                'etiqueta' => is_string($catalogo[$fila->accion] ?? null) ? $catalogo[$fila->accion] : $fila->accion,
                'detalle' => $fila->detalle,
                'ip' => $fila->ip,
            ]);

        if ($filas->currentPage() > $filas->lastPage()) {
            return to_route('auditoria.index', array_filter([...$filtros, 'pagina' => $filas->lastPage() > 1 ? $filas->lastPage() : null]));
        }

        return Inertia::render('Auditoria/Index', [
            'filas' => $filas,
            'filtros' => $filtros,
            // Un EXISTS por acción del catálogo (índice), sin recorrer toda la tabla.
            'acciones' => collect($catalogo)
                ->filter(fn (mixed $etiqueta, string $clave): bool => Auditoria::query()->where('accion', $clave)->exists())
                ->sortBy(fn (mixed $etiqueta): string => (string) $etiqueta)
                ->map(fn (mixed $etiqueta, string $clave): array => ['accion' => $clave, 'etiqueta' => (string) $etiqueta])
                ->values(),
            // Un EXISTS por usuario (índice de usuario_id): pocos usuarios, sin recorrer la tabla.
            'usuarios' => Usuario::query()
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('auditoria')->whereColumn('auditoria.usuario_id', 'usuarios.id'))
                ->where('soporte', false)
                ->orderByRaw('lower(codigo)')
                ->get(['id', 'codigo', 'nombre']),
        ]);
    }
}

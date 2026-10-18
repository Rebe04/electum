<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

/**
 * Filtros del mapa (RF-MAP-01): coordinador (solo admin) y líder. Un valor que no es entero
 * positivo se ignora; uno fuera del alcance no existe (RN-05: 404).
 */
final readonly class FiltrosMapa
{
    public function __construct(public ?Usuario $coordinador = null, public ?Usuario $lider = null) {}

    /**
     * @throws ModelNotFoundException si el coordinador o el líder están fuera del alcance
     */
    public static function desde(Request $request, Usuario $quien): self
    {
        $leidos = FiltrosRegistros::desde($request, $quien);

        $coordinador = $leidos->coordinador === null ? null
            : Usuario::query()->deRol(Rol::Coordinador)->findOrFail($leidos->coordinador);

        $lider = $leidos->lider === null ? null
            : self::lideres($quien, $coordinador)->findOrFail($leidos->lider);

        return new self($coordinador, $lider);
    }

    /**
     * Quienes se pueden elegir como líder: los del alcance que tienen referidos (sin testigos,
     * encuestadores ni soporte) y, si hay coordinador elegido, solo él y sus líderes.
     *
     * @return Builder<Usuario>
     */
    public static function lideres(Usuario $quien, ?Usuario $coordinador): Builder
    {
        return Usuario::query()->visiblePara($quien)
            ->whereNotIn('rol', [Rol::Testigo->value, Rol::Encuestador->value])
            ->where('soporte', false)
            ->when($coordinador, fn (Builder $q, Usuario $c) => $q->where(fn (Builder $q) => $q
                ->where('id', $c->id)
                ->orWhere('coordinador_id', $c->id)));
    }

    /** Los mismos filtros para el scope `Referido::filtrar` (solo activos). */
    public function registros(): FiltrosRegistros
    {
        return new FiltrosRegistros(lider: $this->lider?->id, coordinador: $this->coordinador?->id);
    }

    /** @return array{coordinador: int|null, lider: int|null} */
    public function toArray(): array
    {
        return ['coordinador' => $this->coordinador?->id, 'lider' => $this->lider?->id];
    }
}

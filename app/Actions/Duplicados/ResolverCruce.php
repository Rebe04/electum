<?php

declare(strict_types=1);

namespace App\Actions\Duplicados;

use App\Enums\EstadoReferido;
use App\Events\CruceResuelto;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Resuelve un cruce (RF-DUP-02): conserva el registro elegido y descarta los demás registros activos
 * de la cédula. El alcance lo revisa ReferidoPolicy::resolverCruce, otra vez con los registros bloqueados.
 */
final class ResolverCruce
{
    /**
     * @throws AuthorizationException si algún registro activo quedó fuera del alcance
     * @throws ValidationException si el cruce ya no existe o el registro elegido no es uno de sus activos
     */
    public function handle(Usuario $quien, string $cedula, int $conservarId): void
    {
        DB::transaction(function () use ($quien, $cedula, $conservarId): void {
            // Bloquea los activos de la cédula: si otro usuario resuelve a la vez, al seguir ya no ve el cruce.
            $activos = Referido::query()->activos()->where('cedula', $cedula)->orderBy('id')->lockForUpdate()->get();
            // El controlador ya lo revisó, pero otro líder pudo registrar la cédula antes del bloqueo.
            Gate::forUser($quien)->authorize('resolverCruce', [Referido::class, $cedula]);
            $conservar = $activos->firstWhere('id', $conservarId);

            if ($activos->count() < 2 || $conservar === null) {
                throw ValidationException::withMessages(['conservar_id' => __('duplicados.no_existe')]);
            }

            $lider = $conservar->lider()->firstOrFail();
            $motivo = __('duplicados.motivo', ['codigo' => $lider->codigo, 'nombre' => $lider->nombre]);
            /** @var list<int> $descartados */
            $descartados = $activos->except([$conservar->id])->modelKeys();

            // En bloque y sin eventos de modelo (RF-DUP-02): la auditoría es la del cruce, no un `descarte` por
            // registro. Un observer o listener nuevo de "descartado" no se dispara aquí: debe cubrir este caso aparte.
            Referido::query()->whereKey($descartados)->update([
                'estado' => EstadoReferido::Descartado,
                'motivo_descarte' => $motivo,
                'actualizado_en' => now(),
                'actualizado_por' => $quien->id,
            ]);

            CruceResuelto::dispatch($quien, $cedula, $motivo, $descartados);
        });
    }
}

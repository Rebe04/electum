<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Duplicados\ResolverCruce;
use App\Http\Requests\Duplicados\ResolverCruceRequest;
use App\Models\Referido;
use App\Models\Usuario;
use App\Queries\CrucesDuplicados;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class DuplicadoController extends Controller
{
    /** RF-DUP-01: cruces con algún registro del alcance (sup.), 50 por página. */
    public function index(Request $request, CrucesDuplicados $cruces): Response|RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $grupos = $cruces->paginar($quien)->withQueryString();

        // La página pedida ya no existe, p. ej. tras resolver el último cruce de ella: se va a la última.
        if ($grupos->currentPage() > $grupos->lastPage()) {
            return to_route('duplicados.index', $grupos->lastPage() > 1 ? ['pagina' => $grupos->lastPage()] : []);
        }

        return Inertia::render('Duplicados/Index', ['grupos' => $grupos]);
    }

    /** RF-DUP-02: conserva un registro del cruce y descarta los demás (el alcance, en ReferidoPolicy). */
    public function resolver(ResolverCruceRequest $request, ResolverCruce $resolver): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        Gate::authorize('resolverCruce', [Referido::class, $request->cedula()]);

        $resolver->handle($quien, $request->cedula(), $request->conservarId());
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('duplicados.resuelto')]);

        return back();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Fichas\GuardarFotoLider;
use App\Events\FichaModificada;
use App\Http\Requests\Fichas\SubirFotoRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** RF-FIC-04: foto del líder. El alcance lo revisa UsuarioPolicy::verFicha en cada ruta. */
final class FotoLiderController extends Controller
{
    private const array TIPOS = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function store(SubirFotoRequest $request, Usuario $usuario, GuardarFotoLider $guardar): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();
        $guardar->handle($quien, $usuario, $request->foto());

        return $this->conAviso('usuarios.ficha.foto_guardada');
    }

    public function destroy(Request $request, Usuario $usuario): RedirectResponse
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        if ($usuario->foto !== null) {
            $archivo = $usuario->foto;
            // Primero la base: si fallara, la foto sigue existiendo.
            $usuario->forceFill(['foto' => null])->save();
            Storage::disk('local')->delete($archivo);
            FichaModificada::dispatch($quien, $usuario, 'foto_lider_eliminada');
        }

        return $this->conAviso('usuarios.ficha.foto_eliminada');
    }

    /** La foto nunca es pública: se entrega aquí, privada y sin caché. */
    public function show(Usuario $usuario): StreamedResponse
    {
        abort_if($usuario->foto === null || ! Storage::disk('local')->exists($usuario->foto), 404);

        return Storage::disk('local')->response($usuario->foto, null, [
            // Las de esta versión son JPEG; las importadas del sistema anterior (RF-SIS-09) pueden ser PNG o WebP.
            'Content-Type' => self::TIPOS[pathinfo($usuario->foto, PATHINFO_EXTENSION)] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function conAviso(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __($mensaje)]);

        return back();
    }
}

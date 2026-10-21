<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Support\Normalizador;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class CuentaController extends Controller
{
    /**
     * RF-CTA-01: los datos vienen en `auth.user`; el cambio de contraseña usa `clave.update`. Quien
     * recibe los recordatorios de la agenda ve además su correo y la casilla (RF-CTA-02).
     */
    public function show(Request $request): Response
    {
        /** @var Usuario $quien */
        $quien = $request->user();

        return Inertia::render('Cuenta/Show', [
            'recordatorios' => $quien->rol->recibeRecordatorios()
                ? ['correo' => $quien->correo, 'recibir' => $quien->recibir_recordatorios]
                : null,
        ]);
    }

    /** RF-CTA-02: su correo y si recibe los recordatorios; no se audita (datos propios). */
    public function recordatorios(Request $request): RedirectResponse
    {
        $request->merge(['correo' => ($c = Str::lower(trim(Normalizador::cadena($request->input('correo'))))) === '' ? null : $c]);
        $datos = $request->validate([
            'correo' => ['nullable', 'email:rfc', 'max:120'],
            'recibir' => ['required', 'boolean'],
        ]);

        /** @var Usuario $quien */
        $quien = $request->user();
        $quien->forceFill(['correo' => $datos['correo'], 'recibir_recordatorios' => (bool) $datos['recibir']])->save();
        Inertia::flash('toast', ['tipo' => 'exito', 'mensaje' => __('agenda.recordatorios_guardados')]);

        return back();
    }
}

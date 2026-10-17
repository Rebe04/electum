<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Auditoria;
use App\Models\Referido;
use App\Models\Usuario;
use Illuminate\Http\Request;

/**
 * Auditoría de los referidos (RF-AUD-02). Las importaciones insertan en bloque y se auditan
 * con una sola fila propia (RF-IMP-06).
 */
final class ReferidoObserver
{
    public function __construct(private readonly Request $request) {}

    /** `registro` o `registro_duplicado` (otra persona activa con la misma cédula): `referido #{id}, cédula {c}`. */
    public function created(Referido $referido): void
    {
        $duplicado = Referido::query()->duplicados()->whereKey($referido->id)->exists();

        Auditoria::registrar(
            $this->usuario(),
            $duplicado ? 'registro_duplicado' : 'registro',
            "referido #{$referido->id}, cédula {$referido->cedula}",
        );
    }

    private function usuario(): ?Usuario
    {
        $usuario = $this->request->user();

        return $usuario instanceof Usuario ? $usuario : null;
    }
}

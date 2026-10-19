<?php

declare(strict_types=1);

namespace App\Http\Requests\Listas;

use App\Http\Requests\Importacion\ImportarReferidosRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Revisar o guardar una carga de puestos desde Excel (RF-LIS-08): el archivo (hasta 9 MB) y `guardar`. */
final class ImportarPuestosRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'max:'.ImportarReferidosRequest::MAXIMO_KB],
            'guardar' => ['boolean'],
        ];
    }

    public function archivo(): UploadedFile
    {
        $archivo = $this->file('archivo');

        return $archivo instanceof UploadedFile ? $archivo : abort(422);
    }

    public function guardar(): bool
    {
        return $this->boolean('guardar');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Fichas;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rules\File;

/** Foto del líder (RF-FIC-04): JPG, PNG o WEBP verificados por contenido, de 101 bytes a 1,5 MB. */
final class SubirFotoRequest extends FormRequest
{
    public const int MAXIMO_KB = 1536;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'foto' => [
                'required',
                File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAXIMO_KB),
                function (string $atributo, mixed $valor, Closure $falla): void {
                    if ($valor instanceof UploadedFile && $valor->getSize() <= 100) {
                        $falla(__('validation.image', ['attribute' => __('validation.attributes.foto')]));
                    }
                },
            ],
        ];
    }

    public function foto(): UploadedFile
    {
        $foto = $this->file('foto');

        return $foto instanceof UploadedFile ? $foto : abort(422);
    }
}

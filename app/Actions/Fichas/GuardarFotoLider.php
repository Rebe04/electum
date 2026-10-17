<?php

declare(strict_types=1);

namespace App\Actions\Fichas;

use App\Events\FichaModificada;
use App\Models\Usuario;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Foto del líder (RF-FIC-04) en el disco privado, con nombre al azar; reemplaza y borra la anterior.
 * Se vuelve a codificar como JPEG de hasta 720 px por lado: así no guarda metadatos (EXIF, que
 * puede traer la ubicación GPS) ni lo que viniera escondido en el archivo.
 */
final class GuardarFotoLider
{
    public const string CARPETA = 'fotos/lideres';

    private const int LADO_MAXIMO = 720;

    private const int CALIDAD = 82;

    /** @throws ValidationException si el archivo no se puede abrir como imagen */
    public function handle(Usuario $por, Usuario $lider, UploadedFile $foto): void
    {
        $jpeg = $this->jpeg((string) file_get_contents($foto->getRealPath()));
        $ruta = self::CARPETA.'/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($ruta, $jpeg);

        $anterior = $lider->foto;
        $lider->forceFill(['foto' => $ruta])->save();

        if ($anterior !== null) {
            Storage::disk('local')->delete($anterior);
        }

        FichaModificada::dispatch($por, $lider, 'foto_lider');
    }

    /** La imagen reducida (sin agrandar) y codificada de nuevo como JPEG. */
    private function jpeg(string $contenido): string
    {
        try {
            $original = imagecreatefromstring($contenido);
        } catch (Throwable) {
            $original = false;
        }

        // Pasó la validación por su tipo, pero no se puede abrir: no es una imagen de verdad.
        if (! $original instanceof GdImage) {
            throw ValidationException::withMessages(['foto' => __('validation.image', ['attribute' => __('validation.attributes.foto')])]);
        }

        $ancho = imagesx($original);
        $alto = imagesy($original);
        $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
        $nueva = imagecreatetruecolor(max(1, (int) round($ancho * $escala)), max(1, (int) round($alto * $escala)));
        // Fondo blanco para las transparencias de PNG y WEBP.
        imagefill($nueva, 0, 0, (int) imagecolorallocate($nueva, 255, 255, 255));
        imagecopyresampled($nueva, $original, 0, 0, 0, 0, imagesx($nueva), imagesy($nueva), $ancho, $alto);

        ob_start();
        imagejpeg($nueva, null, self::CALIDAD);

        return (string) ob_get_clean();
    }
}

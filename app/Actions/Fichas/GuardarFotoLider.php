<?php

declare(strict_types=1);

namespace App\Actions\Fichas;

use App\Events\FichaModificada;
use App\Models\Usuario;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

    /** Píxeles a lo más (unos 25 MP): 1,5 MB comprimidos pueden declarar una imagen gigantesca. */
    private const int MAXIMO_PIXELES = 25_000_000;

    /** @throws ValidationException si el archivo no se puede abrir como imagen */
    public function handle(Usuario $por, Usuario $lider, UploadedFile $foto): void
    {
        $jpeg = $this->jpeg($foto->getRealPath());
        $ruta = self::CARPETA.'/'.Str::random(40).'.jpg';
        Storage::disk('local')->put($ruta, $jpeg);

        // Con la fila bloqueada: dos fotos a la vez no dejan archivos huérfanos. La anterior se
        // borra al confirmar; si algo falla, se borra la nueva.
        try {
            $anterior = DB::transaction(function () use ($lider, $ruta): ?string {
                $anterior = Usuario::query()->whereKey($lider->id)->lockForUpdate()->value('foto');
                $lider->forceFill(['foto' => $ruta])->save();

                return is_string($anterior) ? $anterior : null;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($ruta);

            throw $e;
        }

        if ($anterior !== null) {
            Storage::disk('local')->delete($anterior);
        }

        FichaModificada::dispatch($por, $lider, 'foto_lider');
    }

    /** La imagen derecha (orientación EXIF), reducida (sin agrandar) y codificada de nuevo como JPEG. */
    private function jpeg(string $archivo): string
    {
        $contenido = (string) file_get_contents($archivo);

        // Antes de decodificar: una imagen pequeña en bytes puede pedir gigas de memoria.
        $medidas = @getimagesizefromstring($contenido);

        if ($medidas === false || $medidas[0] < 1 || $medidas[1] < 1 || $medidas[0] * $medidas[1] > self::MAXIMO_PIXELES) {
            throw ValidationException::withMessages(['foto' => __('usuarios.ficha.foto_invalida')]);
        }

        try {
            $original = imagecreatefromstring($contenido);
        } catch (Throwable) {
            $original = false;
        }

        // Pasó la validación por su tipo, pero no se puede abrir: no es una imagen de verdad.
        if (! $original instanceof GdImage) {
            throw ValidationException::withMessages(['foto' => __('usuarios.ficha.foto_invalida')]);
        }

        $original = $this->derecha($original, $archivo, $medidas[2]);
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

    /** Un JPEG del celular trae la orientación en el EXIF, que se pierde al codificar: se aplica antes. */
    private function derecha(GdImage $imagen, string $archivo, int $tipo): GdImage
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $imagen;
        }

        $exif = @exif_read_data($archivo);
        $giro = match (is_array($exif) ? ($exif['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $giro === 0 ? $imagen : (imagerotate($imagen, $giro, 0) ?: $imagen);
    }
}

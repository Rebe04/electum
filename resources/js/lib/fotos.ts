// Fotos tomadas en el celular (RF-FIC-04; también el E-14 en RF-DIA-04): se reducen en el
// navegador antes de enviarlas para que suban rápido con poca señal.

export const TEXTO_NO_ES_IMAGEN = 'Seleccione una imagen.';
export const TEXTO_NO_ABRE =
    'No se pudo abrir la foto. Intente tomarla de nuevo.';

/** Abre la imagen elegida; rechaza con el texto para el usuario si no se puede. */
function abrir(archivo: File): Promise<HTMLImageElement> {
    return new Promise((resolver, rechazar) => {
        const url = URL.createObjectURL(archivo);
        const imagen = new Image();

        imagen.onload = () => {
            URL.revokeObjectURL(url);
            resolver(imagen);
        };
        imagen.onerror = () => {
            URL.revokeObjectURL(url);
            rechazar(new Error(TEXTO_NO_ABRE));
        };
        imagen.src = url;
    });
}

/**
 * La foto con su lado mayor en `maxLado` px como mucho (sin agrandarla), en JPEG con `calidad`.
 * Rechaza con un texto para el usuario si el archivo no es una imagen o no se puede abrir.
 */
export async function prepararFoto(
    archivo: File,
    maxLado: number,
    calidad: number,
): Promise<Blob> {
    if (!archivo.type.startsWith('image/')) {
        throw new Error(TEXTO_NO_ES_IMAGEN);
    }

    const imagen = await abrir(archivo);
    const escala = Math.min(
        1,
        maxLado / Math.max(imagen.naturalWidth, imagen.naturalHeight),
    );
    const lienzo = document.createElement('canvas');
    lienzo.width = Math.max(1, Math.round(imagen.naturalWidth * escala));
    lienzo.height = Math.max(1, Math.round(imagen.naturalHeight * escala));
    const contexto = lienzo.getContext('2d');

    if (!contexto) {
        throw new Error(TEXTO_NO_ABRE);
    }

    contexto.fillStyle = '#ffffff';
    contexto.fillRect(0, 0, lienzo.width, lienzo.height);
    contexto.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);

    return new Promise((resolver, rechazar) =>
        lienzo.toBlob(
            (blob) =>
                blob ? resolver(blob) : rechazar(new Error(TEXTO_NO_ABRE)),
            'image/jpeg',
            calidad,
        ),
    );
}

/** Dos iniciales del nombre para la foto que falta ("Ana María Pérez" ⇒ "AP"). */
export function iniciales(nombre: string): string {
    const partes = nombre.trim().split(/\s+/).filter(Boolean);
    const primera = partes[0]?.[0] ?? '';
    const ultima =
        partes.length > 1 ? (partes.at(-1)?.[0] ?? '') : (partes[0]?.[1] ?? '');

    return (primera + ultima).toUpperCase();
}

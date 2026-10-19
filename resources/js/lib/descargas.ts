/** Resultado de pedir un archivo al servidor. */
export type ResultadoDescarga = 'ok' | 'limite' | 'sesion' | 'error';

/**
 * Nombre del archivo según `Content-Disposition` (prefiere `filename*`, en UTF-8); si no viene,
 * `alterno`.
 */
export function nombreDeArchivo(
    disposicion: string | null,
    alterno: string,
): string {
    if (!disposicion) {
        return alterno;
    }

    const extendido = /filename\*=UTF-8''([^;]+)/i.exec(disposicion);

    if (extendido) {
        try {
            return decodeURIComponent(extendido[1].trim());
        } catch {
            // Mal codificado: se usa el nombre simple.
        }
    }

    const simple = /filename="?([^";]+)"?/i.exec(disposicion);

    return simple ? simple[1].trim() : alterno;
}

/**
 * Pide el archivo y lo guarda en el equipo. El servidor arma todo el Excel antes de enviar el
 * primer byte, así que esto deja mostrar "Generando…" mientras tanto (en vez de un enlace que no
 * da señales). Una sesión vencida llega como redirección a una página: no es un archivo.
 */
export async function descargarArchivo(
    url: string,
): Promise<ResultadoDescarga> {
    let respuesta: Response;

    try {
        respuesta = await fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });
    } catch {
        return 'error';
    }

    if (respuesta.status === 429) {
        return 'limite';
    }

    // Sesión vencida, o una regla que pide salir de aquí (p. ej. cambiar la contraseña, 403): el
    // enlace normal lleva a donde corresponde.
    if ([401, 403, 419].includes(respuesta.status)) {
        return 'sesion';
    }

    const tipo = respuesta.headers.get('Content-Type') ?? '';

    if (!respuesta.ok || respuesta.redirected || tipo.includes('text/html')) {
        return respuesta.redirected ? 'sesion' : 'error';
    }

    const archivo = await respuesta.blob();
    const enlace = document.createElement('a');
    enlace.href = URL.createObjectURL(archivo);
    enlace.download = nombreDeArchivo(
        respuesta.headers.get('Content-Disposition'),
        'archivo.xlsx',
    );
    document.body.append(enlace);
    enlace.click();
    enlace.remove();
    // Después del clic: el navegador ya tomó el archivo.
    setTimeout(() => URL.revokeObjectURL(enlace.href), 10_000);

    return 'ok';
}

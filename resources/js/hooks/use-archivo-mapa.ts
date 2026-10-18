import { useEffect, useState } from 'react';

/** Archivos ya pedidos: cambiar de pestaña no los vuelve a descargar. */
const pedidos = new Map<string, Promise<unknown>>();

function pedir(url: string): Promise<unknown> {
    let pedido = pedidos.get(url);

    if (!pedido) {
        pedido = fetch(url, { headers: { Accept: 'application/json' } }).then(
            (respuesta) => {
                if (!respuesta.ok) {
                    throw new Error(`HTTP ${respuesta.status}`);
                }

                return respuesta.json();
            },
        );
        // Si falla, se puede volver a pedir.
        pedido.catch(() => pedidos.delete(url));
        pedidos.set(url, pedido);
    }

    return pedido;
}

type Estado<T> = { url: string | null; datos: T | null; error: boolean };

/**
 * Archivo estático de mapa (RF-MAP-04, doc 04 §7) por su URL; `null` mientras carga o sin URL.
 * Con `error`, la página muestra "No se pudo cargar el mapa. Revise la conexión.".
 */
export function useArchivoMapa<T>(url: string | null): {
    datos: T | null;
    error: boolean;
    reintentar: () => void;
} {
    const [estado, setEstado] = useState<Estado<T>>({
        url: null,
        datos: null,
        error: false,
    });
    const [intento, setIntento] = useState(0);

    useEffect(() => {
        if (url === null) {
            return;
        }

        let vigente = true;

        pedir(url).then(
            (datos) =>
                vigente && setEstado({ url, datos: datos as T, error: false }),
            () => vigente && setEstado({ url, datos: null, error: true }),
        );

        return () => {
            vigente = false;
        };
    }, [url, intento]);

    const actual = estado.url === url;

    return {
        datos: actual ? estado.datos : null,
        error: actual && estado.error,
        reintentar: () => {
            setEstado({ url: null, datos: null, error: false });
            setIntento((n) => n + 1);
        },
    };
}

/** Solo para las pruebas: olvida los archivos pedidos. */
export function olvidarArchivosDeMapa(): void {
    pedidos.clear();
}

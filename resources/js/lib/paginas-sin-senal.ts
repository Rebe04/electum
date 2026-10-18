// RF-SIS-08: copias de las páginas que se abren sin señal (Mis mesas, Mis barrios, ingreso).
import { CACHE_PAGINAS, rutaParaGuardar } from '@/lib/sw-logica';

export { CACHE_PAGINAS };

/**
 * Guarda la página actual para abrirla sin señal. Inertia navega por XHR, así que el service
 * worker no ve la carga de Mis mesas o Mis barrios después de ingresar: la página pide su propio
 * HTML (con señal y con service worker activo) y lo deja en el almacén del service worker.
 */
export async function guardarPaginaActual(): Promise<void> {
    try {
        if (
            !navigator.onLine ||
            typeof caches === 'undefined' ||
            !navigator.serviceWorker?.controller
        ) {
            return;
        }

        const respuesta = await fetch(window.location.pathname, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html' },
        });
        const ruta = rutaParaGuardar(respuesta);

        if (ruta !== null && !respuesta.redirected) {
            await (await caches.open(CACHE_PAGINAS)).put(ruta, respuesta);
        }
    } catch {
        // Sin señal o sin almacén: queda la copia anterior, si la hay.
    }
}

/**
 * Guarda la página ahora y, si el service worker todavía no la controla (primera visita), cuando
 * tome el control. Devuelve la función para dejar de escuchar.
 */
export function prepararPaginaSinSenal(): () => void {
    void guardarPaginaActual();

    const contenedor = navigator.serviceWorker;

    if (!contenedor || contenedor.controller) {
        return () => undefined;
    }

    const alTomarControl = () => void guardarPaginaActual();
    contenedor.addEventListener('controllerchange', alTomarControl, {
        once: true,
    });

    return () =>
        contenedor.removeEventListener('controllerchange', alTomarControl);
}

/**
 * Borra las copias de las páginas al salir: en un celular compartido, quien ingrese después no
 * debe abrir sin señal la página de otra persona. Las colas sin señal (IndexedDB) se conservan:
 * están separadas por usuario.
 */
export async function olvidarPaginas(): Promise<void> {
    try {
        if (typeof caches !== 'undefined') {
            await caches.delete(CACHE_PAGINAS);
        }
    } catch {
        // Sin acceso al almacén (modo privado): no hay copias que borrar.
    }
}

// RF-SIS-08: copias de las páginas que se abren sin señal (Mis mesas, Mis barrios, ingreso).
import {
    CACHE_PAGINAS,
    guardarArchivosDeLaPagina,
    META_COPIA,
    rutaParaGuardar,
} from '@/lib/sw-logica';

export { CACHE_PAGINAS };

/** Entrada del almacén con el id del usuario dueño de las copias. */
export const CLAVE_USUARIO = '/__usuario';

/** Revisión del dueño en curso: guardar una página la espera (nunca guarda sobre copias ajenas). */
let revision: Promise<void> = Promise.resolve();

/**
 * La página que cargó el documento y si el service worker ya la controlaba: esa la guardó él al
 * navegar (no se pide dos veces). Cualquier otra llegó por Inertia (XHR) y hay que guardarla.
 */
const paginaInicial =
    typeof window !== 'undefined' ? window.location.pathname : '';
const controladaAlCargar =
    typeof navigator !== 'undefined' && !!navigator.serviceWorker?.controller;
let primeraPagina = true;

function hayAlmacen(): boolean {
    return typeof caches !== 'undefined';
}

/**
 * Las copias son de un solo usuario (celular compartido): sin sesión (salió, venció o lo
 * desactivaron) se borran; si ingresa otra persona, se borran las de la anterior. Solo con señal:
 * sin señal no se sabe si la sesión sigue.
 */
export function vigilarUsuario(usuario: number | null): Promise<void> {
    revision = (async () => {
        try {
            if (!navigator.onLine || !hayAlmacen()) {
                return;
            }

            if (usuario === null) {
                await caches.delete(CACHE_PAGINAS);

                return;
            }

            const copia = await caches.open(CACHE_PAGINAS);
            const dueno = await (await copia.match(CLAVE_USUARIO))?.text();

            if (dueno !== String(usuario)) {
                await caches.delete(CACHE_PAGINAS);
                await (
                    await caches.open(CACHE_PAGINAS)
                ).put(CLAVE_USUARIO, new Response(String(usuario)));
            }
        } catch {
            // Sin acceso al almacén: no hay copias que cuidar.
        }
    })();

    return revision;
}

/**
 * Guarda la página actual para abrirla sin señal. Inertia navega por XHR, así que el service
 * worker no ve la carga de Mis mesas o Mis barrios después de ingresar: la página pide su propio
 * HTML (con señal y con service worker activo) y lo deja en el almacén del service worker.
 */
export async function guardarPaginaActual(senal?: AbortSignal): Promise<void> {
    try {
        if (
            !navigator.onLine ||
            !hayAlmacen() ||
            !navigator.serviceWorker?.controller
        ) {
            return;
        }

        await revision;
        const respuesta = await fetch(window.location.pathname, {
            credentials: 'same-origin',
            headers: { Accept: 'text/html' },
            signal: senal,
        });
        const ruta = rutaParaGuardar(respuesta);

        if (ruta !== null && !respuesta.redirected && !senal?.aborted) {
            const html = await respuesta.clone().text();
            await (await caches.open(CACHE_PAGINAS)).put(ruta, respuesta);
            await guardarArchivosDeLaPagina(html);
        }
    } catch {
        // Sin señal, cancelada o sin almacén: queda la copia anterior, si la hay.
    }
}

/**
 * Guarda la página: no la primera del documento si el service worker ya la controlaba (la guardó
 * al navegar y no se pide dos veces), sí después de cada visita de Inertia y cuando el service
 * worker toma el control (primera visita). Devuelve la función que cancela lo pendiente.
 */
export function prepararPaginaSinSenal(): () => void {
    const control = new AbortController();
    const contenedor =
        typeof navigator !== 'undefined' ? navigator.serviceWorker : undefined;
    const yaGuardada =
        primeraPagina &&
        controladaAlCargar &&
        window.location.pathname === paginaInicial;
    primeraPagina = false;

    if (!yaGuardada) {
        void guardarPaginaActual(control.signal);
    }

    if (!contenedor || contenedor.controller) {
        return () => control.abort();
    }

    const alTomarControl = () => void guardarPaginaActual(control.signal);
    contenedor.addEventListener('controllerchange', alTomarControl, {
        once: true,
    });

    return () => {
        control.abort();
        contenedor.removeEventListener('controllerchange', alTomarControl);
    };
}

/** Borra las copias de las páginas (al salir). Las colas en IndexedDB siguen: son por usuario. */
export async function olvidarPaginas(): Promise<void> {
    try {
        if (hayAlmacen()) {
            await caches.delete(CACHE_PAGINAS);
        }
    } catch {
        // Sin acceso al almacén (modo privado): no hay copias que borrar.
    }
}

/** ¿Esta página la sirvió el service worker desde su copia (sin señal o señal débil)? */
export function esCopiaSinSenal(): boolean {
    return document.querySelector(`meta[name="${META_COPIA}"]`) !== null;
}

/** Pide al celular no borrar lo guardado (colas sin señal) cuando le falte espacio. */
export function pedirAlmacenamientoPersistente(): void {
    try {
        void navigator.storage?.persist?.();
    } catch {
        // No disponible: el navegador decide.
    }
}

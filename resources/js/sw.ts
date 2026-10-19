/// <reference lib="webworker" />
// Service worker (RF-SIS-08, doc 06 §8): guarda los archivos de la app para abrirla sin señal.
// - Archivos de la app (JS, CSS, fuentes, iconos): precache de Vite; además, los archivos con hash
//   que pida una página guardada y no estén en el precache (otra versión), para que una copia nunca
//   apunte a archivos borrados.
// - Navegaciones: primero la red (5 s si hay copia; un 5xx cuenta como falla). Mis mesas, Mis
//   barrios e ingreso se guardan y, sin señal, se abre la última copia (también al abrir "/").
// - Datos geográficos: copia que se actualiza en segundo plano.
// - Nunca guarda POST ni respuestas JSON con datos de la campaña: esos los guarda la página, por
//   usuario, en IndexedDB.
import { cleanupOutdatedCaches, precacheAndRoute } from 'workbox-precaching';
import {
    CACHE_ARCHIVOS,
    CACHE_MAPAS,
    CACHE_PAGINAS,
    copiasParaNavegar,
    esArchivoDeLaApp,
    esArchivoDeMapa,
    esFallaDelServidor,
    esPaginaSinSenal,
    guardarArchivosDeLaPagina,
    marcarComoCopia,
    ESPERA_RED_MS,
    MAXIMO_ARCHIVOS,
    PAGINA_SIN_COPIA,
    rutaParaGuardar,
} from '@/lib/sw-logica';

declare const self: ServiceWorkerGlobalScope;

const precarga = self.__WB_MANIFEST;
const precargadas = new Set(
    precarga.map(
        (e) =>
            new URL(typeof e === 'string' ? e : e.url, self.location.href)
                .pathname,
    ),
);

precacheAndRoute(precarga);
cleanupOutdatedCaches();

// Al activarse toma la página ya abierta: así la primera visita con señal deja su copia.
self.addEventListener('activate', (evento) => {
    evento.waitUntil(self.clients.claim());
});

// La versión nueva espera a que la persona la acepte (registerType: 'prompt').
self.addEventListener('message', (evento) => {
    if ((evento.data as { type?: string } | null)?.type === 'SKIP_WAITING') {
        void self.skipWaiting();
    }
});

async function copiaPara(ruta: string): Promise<Response | undefined> {
    const copia = await caches.open(CACHE_PAGINAS);

    for (const r of copiasParaNavegar(ruta)) {
        const guardada = await copia.match(r);

        if (guardada) {
            // Marcada: la página sabe que es la copia y muestra la última información guardada.
            return new Response(marcarComoCopia(await guardada.text()), {
                status: guardada.status,
                headers: guardada.headers,
            });
        }
    }

    return undefined;
}

function guardarPagina(evento: FetchEvent, respuesta: Response): void {
    const ruta = rutaParaGuardar(respuesta);

    if (ruta !== null) {
        const paraGuardar = respuesta.clone();
        const paraLeer = respuesta.clone();
        evento.waitUntil(
            (async () => {
                await (await caches.open(CACHE_PAGINAS)).put(ruta, paraGuardar);
                // Sus archivos también, para que la copia abra después de una actualización.
                await guardarArchivosDeLaPagina(await paraLeer.text());
            })(),
        );
    }
}

async function navegar(evento: FetchEvent): Promise<Response> {
    const peticion = evento.request;
    const ruta = new URL(peticion.url).pathname;
    // Solo las páginas sin señal (y el inicio "/") prefieren su copia ante señal débil o un 5xx;
    // las demás pantallas usan una copia únicamente si no hay red.
    const propia =
        esPaginaSinSenal(ruta) || ruta === '/'
            ? await copiaPara(ruta)
            : undefined;
    const red = fetch(peticion);
    red.catch(() => undefined);

    try {
        if (propia) {
            const limite = new Promise<undefined>((listo) =>
                setTimeout(() => listo(undefined), ESPERA_RED_MS),
            );
            const primera = await Promise.race([red, limite]);

            if (primera === undefined) {
                // La red sigue: si responde después, igual se guarda la copia nueva.
                evento.waitUntil(
                    red
                        .then((tarde) => guardarPagina(evento, tarde))
                        .catch(() => undefined),
                );

                return propia;
            }

            if (esFallaDelServidor(primera.status)) {
                return propia;
            }

            guardarPagina(evento, primera);

            return primera;
        }

        const respuesta = await red;
        guardarPagina(evento, respuesta);

        return respuesta;
    } catch {
        return (
            propia ??
            (await copiaPara(ruta)) ??
            new Response(PAGINA_SIN_COPIA, {
                status: 503,
                headers: { 'Content-Type': 'text/html; charset=utf-8' },
            })
        );
    }
}

async function mapa(evento: FetchEvent): Promise<Response> {
    const peticion = evento.request;
    const copia = await caches.open(CACHE_MAPAS);
    const guardada = await copia.match(peticion);
    const deLaRed = fetch(peticion)
        .then(async (respuesta) => {
            if (respuesta.ok) {
                // Solo la versión vigente de cada archivo (`?v=`).
                const ruta = new URL(peticion.url).pathname;
                for (const vieja of await copia.keys()) {
                    if (
                        new URL(vieja.url).pathname === ruta &&
                        vieja.url !== peticion.url
                    ) {
                        await copia.delete(vieja);
                    }
                }
                await copia.put(peticion, respuesta.clone());
            }

            return respuesta;
        })
        .catch(() => undefined);
    evento.waitUntil(deLaRed);

    return guardada ?? (await deLaRed) ?? Response.error();
}

async function archivo(evento: FetchEvent): Promise<Response> {
    const peticion = evento.request;
    const copia = await caches.open(CACHE_ARCHIVOS);
    const guardado = await copia.match(peticion);

    if (guardado) {
        return guardado;
    }

    const respuesta = await fetch(peticion);

    if (respuesta.ok) {
        const paraGuardar = respuesta.clone();
        evento.waitUntil(
            (async () => {
                await copia.put(peticion, paraGuardar);
                const claves = await copia.keys();
                for (const vieja of claves.slice(
                    0,
                    Math.max(0, claves.length - MAXIMO_ARCHIVOS),
                )) {
                    await copia.delete(vieja);
                }
            })(),
        );
    }

    return respuesta;
}

self.addEventListener('fetch', (evento) => {
    const peticion = evento.request;
    const url = new URL(peticion.url);

    if (peticion.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (peticion.mode === 'navigate') {
        evento.respondWith(navegar(evento));
    } else if (esArchivoDeMapa(url.pathname)) {
        evento.respondWith(mapa(evento));
    } else if (
        esArchivoDeLaApp(url.pathname) &&
        !precargadas.has(url.pathname)
    ) {
        evento.respondWith(archivo(evento));
    }
});

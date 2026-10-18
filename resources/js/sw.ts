/// <reference lib="webworker" />
// Service worker (RF-SIS-08, doc 06 §8): guarda los archivos de la app para abrirla sin señal.
// - Archivos de la app (JS, CSS, fuentes, iconos): precache de Vite.
// - Navegaciones: primero la red; Mis mesas, Mis barrios e ingreso se guardan y, sin señal, se abre
//   la última copia (también al abrir "/", el inicio de la app instalada).
// - Datos geográficos: copia que se actualiza en segundo plano.
// - Nunca guarda POST ni respuestas JSON con datos de la campaña: esos los guarda la página, por
//   usuario, en IndexedDB.
import { cleanupOutdatedCaches, precacheAndRoute } from 'workbox-precaching';
import {
    CACHE_MAPAS,
    CACHE_PAGINAS,
    copiasParaNavegar,
    esArchivoDeMapa,
    PAGINA_SIN_COPIA,
    rutaParaGuardar,
} from '@/lib/sw-logica';

declare const self: ServiceWorkerGlobalScope;

precacheAndRoute(self.__WB_MANIFEST);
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

async function navegar(peticion: Request): Promise<Response> {
    try {
        const respuesta = await fetch(peticion);
        const ruta = rutaParaGuardar(respuesta);

        if (ruta !== null) {
            const copia = await caches.open(CACHE_PAGINAS);
            await copia.put(ruta, respuesta.clone());
        }

        return respuesta;
    } catch {
        const copia = await caches.open(CACHE_PAGINAS);

        for (const ruta of copiasParaNavegar(new URL(peticion.url).pathname)) {
            const guardada = await copia.match(ruta);

            if (guardada) {
                return guardada;
            }
        }

        return new Response(PAGINA_SIN_COPIA, {
            status: 503,
            headers: { 'Content-Type': 'text/html; charset=utf-8' },
        });
    }
}

async function mapa(peticion: Request): Promise<Response> {
    const copia = await caches.open(CACHE_MAPAS);
    const guardada = await copia.match(peticion);
    const deLaRed = fetch(peticion)
        .then(async (respuesta) => {
            if (respuesta.ok) {
                await copia.put(peticion, respuesta.clone());
            }

            return respuesta;
        })
        .catch(() => undefined);

    return guardada ?? (await deLaRed) ?? Response.error();
}

self.addEventListener('fetch', (evento) => {
    const peticion = evento.request;

    if (
        peticion.method !== 'GET' ||
        new URL(peticion.url).origin !== self.location.origin
    ) {
        return;
    }

    if (peticion.mode === 'navigate') {
        evento.respondWith(navegar(peticion));
    } else if (esArchivoDeMapa(new URL(peticion.url).pathname)) {
        evento.respondWith(mapa(peticion));
    }
});

// RNF-11: errores del navegador a Sentry, solo si la instalación configuró VITE_SENTRY_DSN.
// Sin DSN no se descarga el SDK. Nunca salen datos personales: ni usuario, ni contenido de
// formularios, ni parámetros de la URL; cédulas, teléfonos y correos se enmascaran.
import type { Breadcrumb, ErrorEvent } from '@sentry/browser';

// 5 o más cifras, también con puntos, espacios o guiones (1.023.456.789, 300-123-4567).
const NUMERO = /\d(?:[ .-]?\d){4,}/g;
const CORREO = /[^\s@()<>,;:"']+@[^\s@()<>,;:"']+\.[a-z]{2,}/gi;

export function enmascarar(texto: string): string {
    return texto.replace(CORREO, '[correo]').replace(NUMERO, '[número]');
}

export function sinParametros(url: string): string {
    return url.split(/[?#]/, 1)[0];
}

export function limpiarMiga(miga: Breadcrumb): Breadcrumb | null {
    // La consola y los clics pueden llevar lo que el usuario escribió.
    if (miga.category === 'console' || miga.category?.startsWith('ui.')) {
        return null;
    }

    const datos: Record<string, unknown> = { ...miga.data };

    for (const clave of ['url', 'from', 'to']) {
        const valor = datos[clave];

        if (typeof valor === 'string') {
            datos[clave] = sinParametros(valor);
        }
    }

    return {
        ...miga,
        message: miga.message ? enmascarar(miga.message) : miga.message,
        data: datos,
    };
}

export function limpiarEvento(evento: ErrorEvent): ErrorEvent {
    delete evento.user;
    delete evento.extra;

    if (evento.request) {
        evento.request = evento.request.url
            ? { url: sinParametros(evento.request.url) }
            : {};
    }

    for (const excepcion of evento.exception?.values ?? []) {
        if (excepcion.value) {
            excepcion.value = enmascarar(excepcion.value);
        }
    }

    if (evento.message) {
        evento.message = enmascarar(evento.message);
    }

    if (evento.breadcrumbs) {
        evento.breadcrumbs = evento.breadcrumbs
            .map(limpiarMiga)
            .filter((miga): miga is Breadcrumb => miga !== null);
    }

    return evento;
}

export async function iniciarMonitoreo(
    dsn: string | undefined = import.meta.env.VITE_SENTRY_DSN,
): Promise<void> {
    if (!dsn) {
        return;
    }

    // Sin señal (o si el archivo falla) la app sigue igual, solo que sin monitoreo.
    const sdk = await import('@sentry/browser').catch(() => null);

    if (!sdk) {
        return;
    }

    const { init } = sdk;

    init({
        dsn,
        // Nada de usuario, cookies, cabeceras, cuerpos ni parámetros de la URL.
        dataCollection: {
            userInfo: false,
            cookies: false,
            httpHeaders: false,
            httpBodies: [],
            urlQueryParams: false,
            stackFrameVariables: false,
        },
        beforeSend: limpiarEvento,
        beforeBreadcrumb: limpiarMiga,
    });
}

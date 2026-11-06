// Envío de una respuesta de consulta desde el celular del encuestador (RF-CON-12).
import { http, HttpResponseError } from '@inertiajs/core';
import { ESPERA_MS } from '@/lib/e14';
import { store as rutaRespuestas } from '@/routes/respuestas';
import type { RespuestaRegistrada } from '@/types/consultas';

export type EnvioRespuesta = {
    cliente_id: string;
    consulta_id: number;
    barrio_id: number;
    respuestas: Record<string, string>;
    /** ISO 8601: hora del celular al guardar. */
    capturada_en: string;
};

export type ResultadoRespuesta =
    | { tipo: 'ok'; respuesta: RespuestaRegistrada }
    | { tipo: 'sin_red' | 'sesion' | 'limite' | 'servidor' }
    | { tipo: 'rechazado'; mensaje: string };

function leerJson(texto: string): Record<string, unknown> {
    try {
        const valor: unknown = JSON.parse(texto);

        return typeof valor === 'object' && valor !== null
            ? (valor as Record<string, unknown>)
            : {};
    } catch {
        return {};
    }
}

/** Primer mensaje de error del servidor (422) o su `message`. */
function mensajeDe(cuerpo: Record<string, unknown>): string {
    const errores = cuerpo.errors;

    if (typeof errores === 'object' && errores !== null) {
        for (const lista of Object.values(errores)) {
            if (Array.isArray(lista) && typeof lista[0] === 'string') {
                return lista[0];
            }
        }
    }

    return typeof cuerpo.message === 'string' && cuerpo.message !== ''
        ? cuerpo.message
        : 'El servidor no aceptó la consulta.';
}

/**
 * Envía una respuesta. Distingue lo que se reintenta solo (sin red, sesión terminada, límite,
 * servidor caído) de lo que el servidor no aceptó, que la cola conserva sin detenerse (RF-CON-12).
 */
export async function enviarRespuesta(
    envio: EnvioRespuesta,
): Promise<ResultadoRespuesta> {
    const control = new AbortController();
    const reloj = setTimeout(() => control.abort(), ESPERA_MS);

    try {
        const respuesta = await http.getClient().request({
            method: 'post',
            url: rutaRespuestas.url(),
            data: {
                cliente_id: envio.cliente_id,
                consulta_id: envio.consulta_id,
                barrio_id: envio.barrio_id,
                capturada_en: envio.capturada_en,
                respuestas: envio.respuestas,
            },
            headers: { Accept: 'application/json' },
            signal: control.signal,
        });

        const cuerpo = leerJson(respuesta.data);

        // Un 200 que no es nuestro (portal cautivo de un wifi, un proxy) no confirma nada: se conserva.
        return typeof cuerpo.hechas === 'number'
            ? { tipo: 'ok', respuesta: cuerpo as RespuestaRegistrada }
            : { tipo: 'servidor' };
    } catch (error) {
        if (!(error instanceof HttpResponseError)) {
            return { tipo: 'sin_red' };
        }

        const estado = error.response.status;

        // 403: la sesión sigue pero no puede enviar ahora (p. ej. contraseña temporal sin cambiar).
        // Como una sesión terminada: se conserva en la cola, no se descarta.
        if (estado === 401 || estado === 403 || estado === 419) {
            return { tipo: 'sesion' };
        }

        if (estado === 429) {
            return { tipo: 'limite' };
        }

        if (estado >= 500) {
            return { tipo: 'servidor' };
        }

        return {
            tipo: 'rechazado',
            mensaje: mensajeDe(leerJson(error.response.data)),
        };
    } finally {
        clearTimeout(reloj);
    }
}

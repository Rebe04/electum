// Formulario E-14 del testigo (RF-DIA-04, RF-DIA-06): cuadre, validación previa, foto y envío.
import { http, HttpResponseError } from '@inertiajs/core';
import { prepararFoto } from '@/lib/fotos';
import { store as rutaReportes } from '@/routes/reportes';
import type { CandidatoE14, ReporteEnviado } from '@/types/dia-e';

/** Lado mayor de la foto del E-14 y calidades JPEG que se prueban hasta quedar en 1,5 MB o menos. */
export const LADO_FOTO = 2000;
export const CALIDADES = [0.8, 0.7, 0.6] as const;
export const MAXIMO_BYTES = 1.5 * 1024 * 1024;
/** Tiempo máximo de un envío: con poca señal una petición puede quedarse colgada. */
export const ESPERA_MS = 60_000;

/**
 * Tiempo máximo para enviar un E-14: 60 s más 1 s por cada 10 KB de foto. Con señal muy débil
 * (EDGE, ~150 kbps) una foto de 1,5 MB tarda unos 80 s: un corte fijo de 60 s la reintentaría sin fin.
 */
export function esperaParaEnvio(foto: Blob | null): number {
    return ESPERA_MS + Math.ceil((foto?.size ?? 0) / 10_240) * 1_000;
}

export const TEXTO_FOTO_PESADA =
    'La foto quedó demasiado pesada. Tómela de nuevo, más cerca del formulario.';

/** Lo que escribe el testigo: texto, para conservar exactamente lo digitado (también en la cola). */
export type CamposE14 = {
    sufragantes: string;
    votos_urna: string;
    blanco: string;
    nulos: string;
    no_marcados: string;
    observaciones: string;
    /** Votos por id de candidato. */
    votos: Record<string, string>;
};

export function camposVacios(): CamposE14 {
    return {
        sufragantes: '',
        votos_urna: '',
        blanco: '',
        nulos: '',
        no_marcados: '',
        observaciones: '',
        votos: {},
    };
}

function entero(valor: string | undefined): number | null {
    const limpio = (valor ?? '').trim();

    return /^\d+$/.test(limpio) ? Number(limpio) : null;
}

/** Suma de votos: candidatos + blanco + nulos + no marcados (RF-DIA-06 a). Lo vacío cuenta 0. */
export function sumaVotos(
    campos: CamposE14,
    candidatos: CandidatoE14[],
): number {
    const deCandidatos = candidatos.reduce(
        (total, c) => total + (entero(campos.votos[c.id]) ?? 0),
        0,
    );

    return (
        deCandidatos +
        (entero(campos.blanco) ?? 0) +
        (entero(campos.nulos) ?? 0) +
        (entero(campos.no_marcados) ?? 0)
    );
}

export type Cuadre = {
    estado: 'parcial' | 'cuadra' | 'descuadra';
    texto: string;
};

/** Indicador de cuadre en vivo (RF-DIA-04): sin urna solo muestra la suma. */
export function cuadre(campos: CamposE14, candidatos: CandidatoE14[]): Cuadre {
    const suma = sumaVotos(campos, candidatos);
    const urna = entero(campos.votos_urna);

    if (urna === null) {
        return { estado: 'parcial', texto: `Suma de votos: ${suma}` };
    }

    return suma === urna
        ? {
              estado: 'cuadra',
              texto: `✓ La suma (${suma}) coincide con los votos en la urna.`,
          }
        : {
              estado: 'descuadra',
              texto: `✕ La suma (${suma}) no coincide con los votos en la urna (${urna}). Revise antes de enviar.`,
          };
}

/**
 * Validación previa en el celular (RF-DIA-04): primero la foto, luego cada número en el orden del
 * formulario. Devuelve el campo y el texto del primer problema, o null si se puede enviar.
 */
export function validarPrevio(
    campos: CamposE14,
    candidatos: CandidatoE14[],
    tieneFoto: boolean,
): { campo: string; mensaje: string } | null {
    if (!tieneFoto) {
        return { campo: 'foto', mensaje: 'Tome la foto del formulario E-14.' };
    }

    const requeridos = [
        {
            clave: 'votos_urna',
            nombre: 'el total de votos en la urna',
            valor: campos.votos_urna,
        },
        ...candidatos.map((c) => ({
            clave: `votos.${c.id}`,
            nombre: `los votos de ${c.nombre}`,
            valor: campos.votos[c.id],
        })),
        {
            clave: 'blanco',
            nombre: 'los votos en blanco',
            valor: campos.blanco,
        },
        { clave: 'nulos', nombre: 'los votos nulos', valor: campos.nulos },
        {
            clave: 'no_marcados',
            nombre: 'los votos no marcados',
            valor: campos.no_marcados,
        },
    ];

    for (const { clave, nombre, valor } of requeridos) {
        if (entero(valor) === null) {
            return {
                campo: clave,
                mensaje: `Escriba ${nombre} (si no hubo, escriba 0).`,
            };
        }
    }

    const sufragantes = campos.sufragantes.trim();

    if (sufragantes !== '' && entero(sufragantes) === null) {
        return {
            campo: 'sufragantes',
            mensaje:
                'Escriba el total de sufragantes solo con números, o déjelo vacío.',
        };
    }

    return null;
}

/**
 * La foto del E-14 lista para enviar (RF-DIA-04): 2.000 px en el lado mayor, JPEG al 80 %, y si
 * pasa de 1,5 MB al 70 % y al 60 %. El lienzo le quita los metadatos (GPS, modelo del celular).
 */
export async function prepararFotoE14(
    archivo: File,
    preparar: typeof prepararFoto = prepararFoto,
): Promise<Blob> {
    for (const calidad of CALIDADES) {
        const foto = await preparar(archivo, LADO_FOTO, calidad);

        if (foto.size <= MAXIMO_BYTES) {
            return foto;
        }
    }

    throw new Error(TEXTO_FOTO_PESADA);
}

/** Lo que se envía (y se guarda en la cola sin señal) de un reporte. */
export type EnvioE14 = {
    cliente_id: string;
    mesa: number;
    campos: CamposE14;
    /** null: corrección sin foto nueva. */
    foto: Blob | null;
};

export function formularioDe(envio: EnvioE14): FormData {
    const datos = new FormData();
    const { campos } = envio;
    datos.append('cliente_id', envio.cliente_id);
    datos.append('mesa', String(envio.mesa));
    datos.append('votos_urna', campos.votos_urna.trim());
    datos.append('blanco', campos.blanco.trim());
    datos.append('nulos', campos.nulos.trim());
    datos.append('no_marcados', campos.no_marcados.trim());

    if (campos.sufragantes.trim() !== '') {
        datos.append('sufragantes', campos.sufragantes.trim());
    }

    if (campos.observaciones.trim() !== '') {
        datos.append('observaciones', campos.observaciones.trim());
    }

    for (const [candidato, votos] of Object.entries(campos.votos)) {
        datos.append(`votos[${candidato}]`, votos.trim());
    }

    if (envio.foto) {
        datos.append('foto', envio.foto, 'e14.jpg');
    }

    return datos;
}

/**
 * Resultado de un envío:
 * - `ok`: guardado (o reintento ya guardado);
 * - `sin_red`: no llegó respuesta (sin señal o se agotó la espera);
 * - `sesion`: la sesión terminó (401, 419);
 * - `limite`: demasiados envíos seguidos (429);
 * - `servidor`: el servidor falló (5xx): se reintenta después;
 * - `rechazado`: el servidor no lo acepta (validación, permiso): no sirve reintentarlo igual.
 */
export type ResultadoEnvio =
    | { tipo: 'ok'; respuesta: ReporteEnviado }
    | { tipo: 'sin_red' | 'sesion' | 'limite' | 'servidor' }
    | { tipo: 'rechazado'; mensaje: string; errores: Record<string, string> };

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

/** Primer mensaje de cada campo de un 422 estándar de Laravel ({message, errors}). */
function erroresDe(cuerpo: Record<string, unknown>): Record<string, string> {
    const errores: Record<string, string> = {};
    const lista = cuerpo.errors;

    if (typeof lista === 'object' && lista !== null) {
        for (const [campo, mensajes] of Object.entries(lista)) {
            if (Array.isArray(mensajes) && typeof mensajes[0] === 'string') {
                errores[campo] = mensajes[0];
            }
        }
    }

    return errores;
}

/** Envía un reporte (en vivo o desde la cola) y clasifica la respuesta (RF-DIA-04, RF-DIA-05). */
export async function enviarE14(envio: EnvioE14): Promise<ResultadoEnvio> {
    const control = new AbortController();
    const reloj = setTimeout(
        () => control.abort(),
        esperaParaEnvio(envio.foto),
    );

    try {
        const respuesta = await http.getClient().request({
            method: 'post',
            url: rutaReportes.url(),
            data: formularioDe(envio),
            headers: { Accept: 'application/json' },
            signal: control.signal,
        });

        const cuerpo = leerJson(respuesta.data);

        // Un 200 que no es nuestro (portal cautivo de un wifi, un proxy) no confirma nada: se conserva.
        return typeof cuerpo.id === 'number'
            ? { tipo: 'ok', respuesta: cuerpo as ReporteEnviado }
            : { tipo: 'servidor' };
    } catch (error) {
        if (!(error instanceof HttpResponseError)) {
            // Sin respuesta: red caída, espera agotada (cancelada) u otra falla de transporte.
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

        const cuerpo = leerJson(error.response.data);
        const errores = erroresDe(cuerpo);
        const mensaje =
            Object.values(errores)[0] ??
            (typeof cuerpo.message === 'string' && cuerpo.message !== ''
                ? cuerpo.message
                : 'El servidor no aceptó el reporte.');

        return { tipo: 'rechazado', mensaje, errores };
    } finally {
        clearTimeout(reloj);
    }
}

/**
 * Identificador del envío para la idempotencia (RF-DIA-04): UUID v4. `randomUUID` solo existe en
 * HTTPS (o localhost); fuera de eso se arma con `getRandomValues`.
 */
export function nuevoClienteId(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');

    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}

import { router } from '@inertiajs/react';
import { mostrarAviso } from '@/lib/avisos';
import {
    consultasPendientesDe,
    fotoDe,
    pendientesDe,
    sincronizar,
    sincronizarConsultas,
} from '@/lib/cola-offline';
import type {
    Decision,
    PendienteConsulta,
    PendienteE14,
    ResultadoSincronizacion,
} from '@/lib/cola-offline';
import { enviarE14 } from '@/lib/e14';
import type { ResultadoEnvio } from '@/lib/e14';
import { enviarRespuesta } from '@/lib/encuesta';
import type { ResultadoRespuesta } from '@/lib/encuesta';
import { login } from '@/routes';

/** Cada cuánto se reintenta la cola con la app abierta: E-14 (RF-DIA-05) y consultas (RF-CON-12). */
export const REINTENTO_E14_MS = 20_000;
export const REINTENTO_CONSULTAS_MS = 60_000;

/** Qué hacer con un pendiente según cómo le fue al enviarlo. */
export function decisionDe(
    resultado: ResultadoEnvio | ResultadoRespuesta,
): Decision {
    switch (resultado.tipo) {
        case 'ok':
            return { tipo: 'enviado' };
        case 'rechazado':
            return { tipo: 'descartar', mensaje: resultado.mensaje };
        case 'sesion':
            return { tipo: 'detener', motivo: 'sesion' };
        default:
            return { tipo: 'detener' };
    }
}

/** Sin sesión, nada se puede enviar: se avisa y se lleva a ingresar (lo guardado se conserva). */
export function avisarSesionTerminada(): void {
    mostrarAviso({
        tipo: 'error',
        mensaje:
            'Su sesión terminó: ingrese de nuevo. Lo guardado en este celular se enviará después.',
    });
    router.visit(login.url());
}

/**
 * Envía los reportes E-14 guardados del usuario y avisa lo enviado y lo rechazado (RF-DIA-05).
 * `null` si no había nada en la cola. La sesión terminada la decide quien llama.
 */
export async function enviarColaE14(
    usuario: number,
): Promise<ResultadoSincronizacion<PendienteE14> | null> {
    if ((await pendientesDe(usuario)).length === 0) {
        return null;
    }

    const resultado = await sincronizar(usuario, async (item) =>
        decisionDe(
            await enviarE14({
                cliente_id: item.cliente_id,
                mesa: item.mesa,
                campos: item.campos,
                foto: fotoDe(item.foto),
            }),
        ),
    );

    for (const { item, mensaje } of resultado.descartados) {
        mostrarAviso({
            tipo: 'error',
            mensaje: `No se pudo enviar la mesa ${item.mesa}: ${mensaje} Vuelva a llenar ese reporte.`,
        });
    }

    if (resultado.enviados > 0) {
        mostrarAviso({
            tipo: 'exito',
            mensaje: `${resultado.enviados} reporte(s) pendiente(s) enviado(s)`,
        });
    }

    return resultado;
}

/** Lo mismo con las respuestas de consultas guardadas (RF-CON-12). */
export async function enviarColaConsultas(
    usuario: number,
): Promise<ResultadoSincronizacion<PendienteConsulta> | null> {
    if ((await consultasPendientesDe(usuario)).length === 0) {
        return null;
    }

    const resultado = await sincronizarConsultas(usuario, async (item) =>
        decisionDe(
            await enviarRespuesta({
                cliente_id: item.cliente_id,
                consulta_id: item.consulta_id,
                barrio_id: item.barrio_id,
                respuestas: item.respuestas,
                capturada_en: item.capturada_en,
            }),
        ),
    );

    for (const { mensaje } of resultado.descartados) {
        mostrarAviso({
            tipo: 'error',
            mensaje: `Una consulta guardada no se pudo enviar: ${mensaje}`,
        });
    }

    if (resultado.enviados > 0) {
        mostrarAviso({
            tipo: 'exito',
            mensaje: `✓ ${resultado.enviados} consulta(s) guardada(s) enviada(s)`,
        });
    }

    return resultado;
}

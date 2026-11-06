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

/** Qué hacer con un reporte E-14 según cómo le fue al enviarlo (RF-DIA-05). */
export function decisionDe(
    resultado: ResultadoEnvio | ResultadoRespuesta,
): Decision {
    switch (resultado.tipo) {
        case 'ok':
            return { tipo: 'enviado' };
        case 'rechazado':
            return { tipo: 'descartar', mensaje: resultado.mensaje };
        default:
            return { tipo: 'detener', motivo: resultado.tipo };
    }
}

/**
 * Qué hacer con una respuesta de consulta (RF-CON-12): solo sale del celular cuando el servidor
 * confirma que la tiene, aunque sea por revisar. Si no la acepta, sigue guardada aquí.
 */
export function decisionDeConsulta(resultado: ResultadoRespuesta): Decision {
    switch (resultado.tipo) {
        case 'ok':
            return resultado.respuesta.por_revisar
                ? {
                      tipo: 'por_revisar',
                      mensaje: resultado.respuesta.motivo ?? '',
                  }
                : { tipo: 'enviado' };
        case 'rechazado':
            return { tipo: 'conservar', mensaje: resultado.mensaje };
        default:
            return { tipo: 'detener', motivo: resultado.tipo };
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
 * Envío en curso de cada cola. Si la página y el layout piden enviar a la vez (al cambiar de
 * pantalla), el segundo recibe el mismo resultado sin repetir los avisos.
 */
const enCurso: {
    e14?: Promise<ResultadoSincronizacion<PendienteE14> | null>;
    consultas?: Promise<ResultadoSincronizacion<PendienteConsulta> | null>;
} = {};

/**
 * Envía los reportes E-14 guardados del usuario y avisa lo enviado y lo rechazado (RF-DIA-05).
 * `null` si no había nada en la cola. La sesión terminada la decide quien llama.
 */
export function enviarColaE14(
    usuario: number,
): Promise<ResultadoSincronizacion<PendienteE14> | null> {
    enCurso.e14 ??= enviarE14Guardados(usuario).finally(() => {
        delete enCurso.e14;
    });

    return enCurso.e14;
}

/**
 * Lo mismo con las respuestas de consultas guardadas (RF-CON-12). `callarEnviadas`: quien acaba de
 * guardar ya avisó "Consulta guardada"; no se repite que se envió.
 */
export function enviarColaConsultas(
    usuario: number,
    callarEnviadas = false,
): Promise<ResultadoSincronizacion<PendienteConsulta> | null> {
    enCurso.consultas ??= enviarConsultasGuardadas(
        usuario,
        callarEnviadas,
    ).finally(() => {
        delete enCurso.consultas;
    });

    return enCurso.consultas;
}

async function enviarE14Guardados(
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

async function enviarConsultasGuardadas(
    usuario: number,
    callarEnviadas: boolean,
): Promise<ResultadoSincronizacion<PendienteConsulta> | null> {
    if ((await consultasPendientesDe(usuario)).length === 0) {
        return null;
    }

    const resultado = await sincronizarConsultas(usuario, async (item) =>
        decisionDeConsulta(
            await enviarRespuesta({
                cliente_id: item.cliente_id,
                consulta_id: item.consulta_id,
                barrio_id: item.barrio_id,
                respuestas: item.respuestas,
                capturada_en: item.capturada_en,
            }),
        ),
    );

    for (const { mensaje } of resultado.porRevisar) {
        mostrarAviso({
            tipo: 'aviso',
            mensaje: `Una consulta no se contó todavía: ${mensaje} Quedó guardada para que el administrador la revise.`,
        });
    }

    if (resultado.enviados > 0 && !callarEnviadas) {
        mostrarAviso({
            tipo: 'exito',
            mensaje: `✓ ${resultado.enviados} consulta(s) guardada(s) enviada(s)`,
        });
    }

    return resultado;
}

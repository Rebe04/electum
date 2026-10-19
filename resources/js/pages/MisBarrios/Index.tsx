import { http, HttpResponseError } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import FlujoConsulta from '@/components/consultas/flujo-consulta';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { mostrarAviso } from '@/lib/avisos';
import {
    consultasPendientesDe,
    guardarConsultaPendiente,
    guardarUltimaInfo,
    sincronizarConsultas,
    ultimaInfo,
} from '@/lib/cola-offline';
import {
    esCopiaSinSenal,
    pedirAlmacenamientoPersistente,
    prepararPaginaSinSenal,
} from '@/lib/paginas-sin-senal';
import type { Decision, PendienteConsulta } from '@/lib/cola-offline';
import { nuevoClienteId } from '@/lib/e14';
import { enviarRespuesta } from '@/lib/encuesta';
import type { EnvioRespuesta, ResultadoRespuesta } from '@/lib/encuesta';
import { num } from '@/lib/formato';
import { login } from '@/routes';
import { datos as rutaDatos } from '@/routes/barrios/mios';
import type {
    BarrioAsignado,
    ConsultaEnCampo,
    MisBarrios,
} from '@/types/consultas';

type Props = { datos: MisBarrios };

/** Cada cuánto se reintenta la cola con la app abierta (RF-CON-12). */
const REINTENTO_MS = 60_000;
const ULTIMA_INFO = 'barrios';

/** Por qué quedó en la cola una consulta que no se pudo enviar ahora (RF-CON-12). */
const AVISO_COLA = {
    sin_red:
        'Sin señal: la consulta quedó guardada en este celular y se enviará sola.',
    sesion: 'Su sesión terminó: la consulta quedó guardada en este celular. Ingrese de nuevo para enviarla.',
    limite: 'Demasiados envíos seguidos: la consulta quedó guardada en este celular y se enviará sola en un momento.',
    servidor:
        'El servidor no respondió: la consulta quedó guardada en este celular y se enviará sola.',
} as const;

function decisionDe(resultado: ResultadoRespuesta): Decision {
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

function envioDe(p: PendienteConsulta): EnvioRespuesta {
    return {
        cliente_id: p.cliente_id,
        consulta_id: p.consulta_id,
        barrio_id: p.barrio_id,
        respuestas: p.respuestas,
        capturada_en: p.capturada_en,
    };
}

/**
 * Mis barrios del encuestador (RF-CON-11, RF-CON-12, doc 06 §5.16): su avance por barrio y el
 * flujo de la consulta como estado de la misma página, para que funcione sin señal; lo que no se
 * pudo enviar queda en la cola del celular y se envía solo. Solo ve su propio avance (RN-18).
 */
export default function MisBarriosIndex({ datos: inicial }: Props) {
    const usuario = usePage().props.auth.user?.id ?? 0;
    const [datos, setDatos] = useState<MisBarrios>(inicial);
    const [sinSenal, setSinSenal] = useState(false);
    const [pendientes, setPendientes] = useState<PendienteConsulta[]>([]);
    const [consultando, setConsultando] = useState<ConsultaEnCampo | null>(
        null,
    );
    const [sincronizando, setSincronizando] = useState(false);
    const viendoGuardado = useRef(false);
    viendoGuardado.current = sinSenal;

    const cargarPendientes = useCallback(async () => {
        setPendientes(await consultasPendientesDe(usuario));
    }, [usuario]);

    /** Sin sesión, nada se puede enviar: se avisa y se lleva a ingresar (lo guardado se conserva). */
    const sesionTerminada = useCallback(() => {
        mostrarAviso({
            tipo: 'error',
            mensaje:
                'Su sesión terminó: ingrese de nuevo. Lo guardado en este celular se enviará después.',
        });
        router.visit(login.url());
    }, []);

    const refrescar = useCallback(async () => {
        try {
            const respuesta = await http.getClient().request({
                method: 'get',
                url: rutaDatos.url(),
                headers: { Accept: 'application/json' },
            });
            const nuevos = JSON.parse(respuesta.data) as MisBarrios;
            setDatos(nuevos);
            setSinSenal(false);
            void guardarUltimaInfo(ULTIMA_INFO, usuario, nuevos);
        } catch (error) {
            if (
                error instanceof HttpResponseError &&
                [401, 419].includes(error.response.status)
            ) {
                sesionTerminada();

                return;
            }

            setSinSenal(!(error instanceof HttpResponseError));
        }
    }, [usuario, sesionTerminada]);

    const sincronizarCola = useCallback(async () => {
        if ((await consultasPendientesDe(usuario)).length === 0) {
            return;
        }

        setSincronizando(true);

        try {
            const resultado = await sincronizarConsultas(
                usuario,
                async (item) =>
                    decisionDe(await enviarRespuesta(envioDe(item))),
            );

            if (resultado.sesionTerminada) {
                sesionTerminada();
            }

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

            if (resultado.enviados > 0 || resultado.descartados.length > 0) {
                void refrescar();
            }
        } finally {
            setSincronizando(false);
            await cargarPendientes();
        }
    }, [usuario, cargarPendientes, refrescar, sesionTerminada]);

    // Al abrir: guarda lo descargado para sin señal (o muestra lo último descargado) y envía lo
    // que haya quedado en la cola; luego cada 60 s y al volver la señal.
    useEffect(() => {
        void (async () => {
            // Una copia servida sin señal (o con señal débil) no pisa la última información descargada.
            if (navigator.onLine && !esCopiaSinSenal()) {
                await guardarUltimaInfo(ULTIMA_INFO, usuario, inicial);
            } else {
                const ultima = await ultimaInfo<MisBarrios>(
                    ULTIMA_INFO,
                    usuario,
                );

                if (ultima) {
                    setDatos(ultima);
                }

                setSinSenal(true);
            }

            await cargarPendientes();
            await sincronizarCola();
        })();
        // RF-SIS-08: copia de esta página para abrirla sin señal, y que el celular no borre la cola.
        const dejarDeGuardar = prepararPaginaSinSenal();
        pedirAlmacenamientoPersistente();

        const reloj = window.setInterval(() => {
            if (viendoGuardado.current) {
                void refrescar();
            }

            void sincronizarCola();
        }, REINTENTO_MS);
        const alVolver = () => {
            void refrescar();
            void sincronizarCola();
        };
        window.addEventListener('online', alVolver);

        return () => {
            window.clearInterval(reloj);
            window.removeEventListener('online', alVolver);
            dejarDeGuardar();
        };
    }, [inicial, usuario, cargarPendientes, sincronizarCola, refrescar]);

    async function guardar(
        consulta: ConsultaEnCampo,
        barrio: BarrioAsignado,
        respuestas: Record<string, string>,
    ): Promise<void> {
        const envio: EnvioRespuesta = {
            cliente_id: nuevoClienteId(),
            consulta_id: consulta.id,
            barrio_id: barrio.id,
            respuestas,
            capturada_en: new Date().toISOString(),
        };
        const resultado = await enviarRespuesta(envio);

        if (resultado.tipo === 'ok') {
            mostrarAviso({
                tipo: 'exito',
                mensaje: `✓ Consulta guardada · ${barrio.nombre}`,
            });
            setConsultando(null);
            void refrescar();

            return;
        }

        if (resultado.tipo === 'rechazado') {
            mostrarAviso({ tipo: 'error', mensaje: resultado.mensaje });
            setConsultando(null);
            void refrescar();

            return;
        }

        // D-2: sin red, sesión terminada, límite o servidor caído: queda en la cola.
        await guardarConsultaPendiente({
            ...envio,
            usuario,
            barrio: barrio.nombre,
            guardado_en: new Date().toISOString(),
        });
        await cargarPendientes();
        mostrarAviso({
            tipo: resultado.tipo === 'sin_red' ? 'aviso' : 'error',
            mensaje: AVISO_COLA[resultado.tipo],
        });
        setConsultando(null);

        if (resultado.tipo === 'sesion') {
            router.visit(login.url());
        }
    }

    if (consultando !== null) {
        return (
            <>
                <Head title="Nueva consulta" />
                <FlujoConsulta
                    key={consultando.id}
                    consulta={consultando}
                    onCancelar={() => setConsultando(null)}
                    onGuardar={(barrio, respuestas) =>
                        guardar(consultando, barrio, respuestas)
                    }
                />
            </>
        );
    }

    const enCola = (consulta: number, barrio: number) =>
        pendientes.filter(
            (p) => p.consulta_id === consulta && p.barrio_id === barrio,
        ).length;

    return (
        <>
            <Head title="Mis barrios" />

            <div className="grid gap-4">
                <h1 className="font-semibold">Mis barrios</h1>

                {sinSenal && (
                    <p
                        role="status"
                        className="rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                    >
                        Sin señal: está viendo la última información descargada.
                    </p>
                )}

                {pendientes.length > 0 && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-info-fondo p-3 text-sm text-info"
                    >
                        <p>
                            {pendientes.length} consulta(s) guardada(s) en este
                            celular esperando señal. Se enviarán solas.
                        </p>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={sincronizando}
                            onClick={() => void sincronizarCola()}
                        >
                            {sincronizando && <Spinner />}
                            Reintentar ahora
                        </Button>
                    </div>
                )}

                {datos.consultas.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-4 text-suave shadow-tarjeta">
                        No tiene consultas abiertas asignadas. Comuníquese con
                        el administrador.
                    </p>
                ) : (
                    datos.consultas.map((c) => (
                        <section
                            key={c.id}
                            className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4"
                            aria-labelledby={`consulta-${c.id}`}
                        >
                            <h2
                                id={`consulta-${c.id}`}
                                className="font-semibold"
                            >
                                Consulta: {c.nombre}
                            </h2>
                            <ul className="grid gap-3">
                                {c.barrios.map((b) => {
                                    const cola = enCola(c.id, b.id);
                                    const hechas = b.hechas + cola;
                                    const pct =
                                        b.meta > 0
                                            ? Math.min(
                                                  100,
                                                  (hechas / b.meta) * 100,
                                              )
                                            : 0;

                                    return (
                                        <li key={b.id} className="grid gap-1">
                                            <div className="flex flex-wrap justify-between gap-2 text-sm">
                                                <span className="font-semibold">
                                                    {b.nombre}
                                                </span>
                                                <span>
                                                    Mi avance: {num(hechas)} de{' '}
                                                    {num(b.meta)}
                                                    {cola > 0 &&
                                                        ` (${cola} sin enviar)`}
                                                </span>
                                            </div>
                                            <div className="h-2 overflow-hidden rounded-full bg-neutro-fondo">
                                                <div
                                                    className="h-full rounded-full bg-consulta"
                                                    style={{ width: `${pct}%` }}
                                                />
                                            </div>
                                        </li>
                                    );
                                })}
                            </ul>
                            <Button
                                className="min-h-12 bg-consulta text-white hover:bg-consulta/90"
                                onClick={() => setConsultando(c)}
                            >
                                + Nueva consulta
                            </Button>
                        </section>
                    ))
                )}

                <p className="text-sm text-suave">
                    Usted solo ve su propio avance. Los resultados los ve el
                    administrador.
                </p>
            </div>
        </>
    );
}

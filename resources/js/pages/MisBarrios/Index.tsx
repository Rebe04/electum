import { http, HttpResponseError } from '@inertiajs/core';
import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import FlujoConsulta from '@/components/consultas/flujo-consulta';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { mostrarAviso } from '@/lib/avisos';
import {
    almacenamientoDisponible,
    borrarUltimaInfo,
    consultasPendientesDe,
    guardarConsultaPendiente,
    guardarUltimaInfo,
    ultimaInfo,
} from '@/lib/cola-offline';
import { normalizarMisBarrios, SIN_ENVIAR_MS } from '@/lib/consultas';
import type { BorradorConsulta } from '@/lib/consultas';
import {
    esCopiaSinSenal,
    pedirAlmacenamientoPersistente,
    prepararPaginaSinSenal,
} from '@/lib/paginas-sin-senal';
import type { PendienteConsulta } from '@/lib/cola-offline';
import { nuevoClienteId } from '@/lib/e14';
import {
    avisarSesionTerminada,
    enviarColaConsultas,
    REINTENTO_CONSULTAS_MS,
} from '@/lib/envio-cola';
import { num } from '@/lib/formato';
import { datos as rutaDatos } from '@/routes/barrios/mios';
import type {
    BarrioAsignado,
    ConsultaEnCampo,
    MisBarrios,
} from '@/types/consultas';

type Props = { datos: MisBarrios };

const ULTIMA_INFO = 'barrios';
/** El avance de la consulta sin terminar (RF-CON-11). */
const BORRADOR = 'borrador-consulta';

const NO_PUEDE_GUARDAR =
    'Este celular no puede guardar consultas (modo privado o sin espacio). Abra la app normalmente o libere espacio.';
const NO_SE_GUARDO =
    'No se pudo guardar en este celular. No cierre la app hasta que se envíe.';

/** Por qué sigue en la cola una consulta que no se pudo enviar ahora (RF-CON-12). */
const AVISO_COLA = {
    sin_red:
        'Sin señal: la consulta quedó guardada en este celular y se enviará sola.',
    limite: 'Demasiados envíos seguidos: la consulta quedó guardada en este celular y se enviará sola en un momento.',
    servidor:
        'El servidor no respondió: la consulta quedó guardada en este celular y se enviará sola.',
} as const;

/**
 * Mis barrios del encuestador (RF-CON-11, RF-CON-12, doc 06 §5.16): su avance por barrio y el
 * flujo de la consulta como estado de la misma página, para que funcione sin señal; lo que no se
 * pudo enviar queda en la cola del celular y se envía solo. Solo ve su propio avance (RN-18).
 */
export default function MisBarriosIndex({ datos: inicial }: Props) {
    const usuario = usePage().props.auth.user?.id ?? 0;
    const [datos, setDatos] = useState<MisBarrios>(() =>
        normalizarMisBarrios(inicial),
    );
    const [sinSenal, setSinSenal] = useState(false);
    const [pendientes, setPendientes] = useState<PendienteConsulta[]>([]);
    const [consultando, setConsultando] = useState<ConsultaEnCampo | null>(
        null,
    );
    const [sincronizando, setSincronizando] = useState(false);
    const [noEnviadas, setNoEnviadas] = useState(0);
    const [borrador, setBorrador] = useState<BorradorConsulta | null>(null);
    const [retomando, setRetomando] = useState<BorradorConsulta | null>(null);
    const viendoGuardado = useRef(false);
    viendoGuardado.current = sinSenal;

    const cargarPendientes = useCallback(async () => {
        setPendientes(await consultasPendientesDe(usuario));
    }, [usuario]);

    const refrescar = useCallback(async () => {
        try {
            const respuesta = await http.getClient().request({
                method: 'get',
                url: rutaDatos.url(),
                headers: { Accept: 'application/json' },
            });
            const nuevos = normalizarMisBarrios(
                JSON.parse(respuesta.data) as MisBarrios,
            );
            setDatos(nuevos);
            setSinSenal(false);
            void guardarUltimaInfo(ULTIMA_INFO, usuario, nuevos);
        } catch (error) {
            if (
                error instanceof HttpResponseError &&
                [401, 419].includes(error.response.status)
            ) {
                avisarSesionTerminada();

                return;
            }

            setSinSenal(!(error instanceof HttpResponseError));
        }
    }, [usuario]);

    const sincronizarCola = useCallback(
        async (callarEnviadas = false) => {
            if ((await consultasPendientesDe(usuario)).length === 0) {
                setNoEnviadas(0);

                return null;
            }

            setSincronizando(true);

            try {
                const resultado = await enviarColaConsultas(
                    usuario,
                    callarEnviadas,
                );

                if (resultado?.sesionTerminada) {
                    avisarSesionTerminada();
                }

                if (resultado && !resultado.detenido) {
                    setNoEnviadas(resultado.conservados);
                }

                if (
                    resultado &&
                    (resultado.enviados > 0 || resultado.porRevisar.length > 0)
                ) {
                    void refrescar();
                }

                return resultado;
            } finally {
                setSincronizando(false);
                await cargarPendientes();
            }
        },
        [usuario, cargarPendientes, refrescar],
    );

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
                    setDatos(normalizarMisBarrios(ultima));
                }

                setSinSenal(true);
            }

            setBorrador(await ultimaInfo<BorradorConsulta>(BORRADOR, usuario));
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
        }, REINTENTO_CONSULTAS_MS);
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

    function olvidarBorrador() {
        setBorrador(null);
        setRetomando(null);
        void borrarUltimaInfo(BORRADOR, usuario);
    }

    /** Abre el flujo si el celular puede guardar de verdad (RF-CON-12). */
    async function abrir(
        consulta: ConsultaEnCampo,
        retomar: BorradorConsulta | null = null,
    ): Promise<void> {
        if (!(await almacenamientoDisponible())) {
            mostrarAviso({ tipo: 'error', mensaje: NO_PUEDE_GUARDAR });

            return;
        }

        setRetomando(retomar);
        setConsultando(consulta);
    }

    /**
     * RF-CON-12: primero queda en el celular y después se envía por la cola. Así, cerrar la app,
     * apagar el celular o perder la señal mientras se envía no pierde nada.
     */
    async function guardar(
        consulta: ConsultaEnCampo,
        barrio: BarrioAsignado,
        respuestas: Record<string, string>,
    ): Promise<void> {
        const ahora = new Date().toISOString();
        const persistida = await guardarConsultaPendiente({
            cliente_id: nuevoClienteId(),
            consulta_id: consulta.id,
            barrio_id: barrio.id,
            respuestas,
            capturada_en: ahora,
            usuario,
            barrio: barrio.nombre,
            guardado_en: ahora,
        });

        olvidarBorrador();
        mostrarAviso(
            persistida
                ? {
                      tipo: 'exito',
                      mensaje: `✓ Consulta guardada · ${barrio.nombre}`,
                  }
                : { tipo: 'error', mensaje: NO_SE_GUARDO },
        );
        setConsultando(null);
        await cargarPendientes();

        void sincronizarCola(true).then((resultado) => {
            const motivo = resultado?.motivo;

            if (persistida && motivo && motivo !== 'sesion') {
                mostrarAviso({
                    tipo: motivo === 'sin_red' ? 'aviso' : 'error',
                    mensaje: AVISO_COLA[motivo],
                });
            }
        });
    }

    if (consultando !== null) {
        return (
            <>
                <Head title="Nueva consulta" />
                <FlujoConsulta
                    key={consultando.id}
                    consulta={consultando}
                    borrador={retomando}
                    onAvance={(avance) => {
                        setBorrador(avance);
                        void guardarUltimaInfo(BORRADOR, usuario, avance);
                    }}
                    onCancelar={() => {
                        olvidarBorrador();
                        setConsultando(null);
                    }}
                    onGuardar={(barrio, respuestas) =>
                        guardar(consultando, barrio, respuestas)
                    }
                />
            </>
        );
    }

    // El borrador sirve si su consulta, su barrio y sus preguntas siguen disponibles (RF-CON-11).
    const delBorrador = datos.consultas.find(
        (c) =>
            c.id === borrador?.consulta_id &&
            c.barrios.some((b) => b.id === borrador.barrio_id) &&
            (borrador.paso === 'revision'
                ? c.preguntas.every(
                      (p) => borrador.respuestas[String(p.id)] !== undefined,
                  )
                : borrador.paso < c.preguntas.length) &&
            Object.keys(borrador.respuestas).every((clave) =>
                c.preguntas.some((p) => String(p.id) === clave),
            ),
    );
    // Las que el servidor no aceptó tienen su propio aviso: esas no se envían solas.
    const esperando = Math.max(0, pendientes.length - noEnviadas);
    const antiguas = pendientes.filter(
        (p) => Date.now() - Date.parse(p.guardado_en) > SIN_ENVIAR_MS,
    ).length;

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

                {borrador !== null && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                    >
                        <p>
                            {delBorrador
                                ? `Tiene una consulta sin terminar en ${borrador.barrio}.`
                                : 'La consulta sin terminar ya no está disponible.'}
                        </p>
                        <div className="flex gap-2">
                            {delBorrador && (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        void abrir(delBorrador, borrador)
                                    }
                                >
                                    Continuar
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={olvidarBorrador}
                            >
                                Descartar
                            </Button>
                        </div>
                    </div>
                )}

                {antiguas > 0 && (
                    <p
                        role="alert"
                        className="rounded-lg bg-peligro-fondo p-3 text-sm text-peligro"
                    >
                        Tiene {num(antiguas)} consulta(s) sin enviar desde hace
                        más de un día. Conéctese a internet con la app abierta
                        para enviarlas.
                    </p>
                )}

                {noEnviadas > 0 && (
                    <p
                        role="alert"
                        className="rounded-lg bg-peligro-fondo p-3 text-sm text-peligro"
                    >
                        {num(noEnviadas)} consulta(s) no se pudieron enviar.
                        Quedan guardadas en este celular; comuníquese con el
                        administrador.
                    </p>
                )}

                {esperando > 0 && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-info-fondo p-3 text-sm text-info"
                    >
                        <p>
                            {esperando} consulta(s) guardada(s) en este celular
                            esperando señal. Se enviarán solas.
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
                                onClick={() => void abrir(c)}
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

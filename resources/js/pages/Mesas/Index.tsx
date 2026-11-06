import { http, HttpResponseError } from '@inertiajs/core';
import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import FormularioE14 from '@/components/dia-e/formulario-e14';
import ListaMesas from '@/components/dia-e/lista-mesas';
import { mostrarAviso } from '@/lib/avisos';
import {
    esperarSincronizacion,
    conEnvioDirecto,
    fotoGuardada,
    guardarPendiente,
    guardarUltimaInfo,
    pendientesDe,
    quitarPendiente,
    ultimaInfo,
} from '@/lib/cola-offline';
import {
    esCopiaSinSenal,
    pedirAlmacenamientoPersistente,
    prepararPaginaSinSenal,
} from '@/lib/paginas-sin-senal';
import type { PendienteE14 } from '@/lib/cola-offline';
import { enviarE14 } from '@/lib/e14';
import type { EnvioE14 } from '@/lib/e14';
import {
    avisarSesionTerminada,
    enviarColaE14,
    REINTENTO_E14_MS,
} from '@/lib/envio-cola';
import { login } from '@/routes';
import { datos as rutaDatos } from '@/routes/mesas';
import type { MisMesas, ReporteEnviado } from '@/types/dia-e';

const ULTIMA_INFO = 'mesas';

/** Por qué quedó en la cola un reporte que no se pudo enviar ahora (RF-DIA-05). */
const AVISO_COLA = {
    sin_red:
        'Sin señal: el reporte quedó guardado en este celular y se enviará solo cuando vuelva la conexión.',
    sesion: 'Su sesión terminó: el reporte quedó guardado en este celular. Ingrese de nuevo para enviarlo.',
    limite: 'Demasiados envíos seguidos: el reporte quedó guardado en este celular y se enviará solo en un momento.',
    servidor:
        'El servidor no respondió: el reporte quedó guardado en este celular y se enviará solo.',
} as const;

function avisoEnviada(mesa: number, respuesta: ReporteEnviado): void {
    const alertas = respuesta.alertas ?? [];

    mostrarAviso(
        alertas.length > 0
            ? {
                  tipo: 'aviso',
                  mensaje: `Mesa ${mesa} enviada. Atención: ${alertas.join(' ')}`,
              }
            : { tipo: 'exito', mensaje: `✓ Mesa ${mesa} enviada` },
    );
}

/**
 * Mis mesas del testigo (RF-DIA-02…05, doc 06 §5.13): la lista y el formulario E-14 son estados de
 * la misma página, para que funcione sin señal; lo que no se pudo enviar queda en la cola del
 * celular y se envía solo.
 */
export default function MesasIndex(props: MisMesas) {
    const usuario = usePage().props.auth.user?.id ?? 0;
    const [datos, setDatos] = useState<MisMesas>(props);
    const [sinSenal, setSinSenal] = useState(false);
    const [pendientes, setPendientes] = useState<PendienteE14[]>([]);
    const [vista, setVista] = useState<number | null>(null);
    const [sincronizando, setSincronizando] = useState(false);
    // Para el reloj y el evento `online`, sin volver a crearlos en cada cambio.
    const viendoGuardado = useRef(false);
    viendoGuardado.current = sinSenal;

    const cargarPendientes = useCallback(async () => {
        setPendientes(await pendientesDe(usuario));
    }, [usuario]);

    const refrescar = useCallback(async () => {
        try {
            const respuesta = await http.getClient().request({
                method: 'get',
                url: rutaDatos.url(),
                headers: { Accept: 'application/json' },
            });
            const nuevos = JSON.parse(respuesta.data) as MisMesas;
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

    const sincronizarCola = useCallback(async () => {
        if ((await pendientesDe(usuario)).length === 0) {
            return;
        }

        setSincronizando(true);

        try {
            const resultado = await enviarColaE14(usuario);

            if (resultado?.sesionTerminada) {
                avisarSesionTerminada();
            }

            if (
                resultado &&
                (resultado.enviados > 0 || resultado.descartados.length > 0)
            ) {
                void refrescar();
            }
        } finally {
            setSincronizando(false);
            await cargarPendientes();
        }
    }, [usuario, cargarPendientes, refrescar]);

    // Al abrir: guarda lo descargado para sin señal (o, si se abrió sin señal, muestra lo último
    // descargado) y envía lo que haya quedado en la cola; luego cada 20 s y al volver la señal.
    useEffect(() => {
        void (async () => {
            // Una copia servida sin señal (o con señal débil) no pisa la última información descargada.
            if (navigator.onLine && !esCopiaSinSenal()) {
                await guardarUltimaInfo(ULTIMA_INFO, usuario, props);
            } else {
                const ultima = await ultimaInfo<MisMesas>(ULTIMA_INFO, usuario);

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

        // Con la información guardada a la vista, también se intenta descargar la actual.
        const reloj = window.setInterval(() => {
            if (viendoGuardado.current) {
                void refrescar();
            }

            void sincronizarCola();
        }, REINTENTO_E14_MS);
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
    }, [props, usuario, cargarPendientes, sincronizarCola, refrescar]);

    async function quitarDeLaMesa(mesa: number): Promise<void> {
        for (const previo of await pendientesDe(usuario)) {
            if (previo.mesa === mesa) {
                await quitarPendiente(previo.cliente_id);
            }
        }
    }

    async function dejarEnCola(envio: EnvioE14): Promise<void> {
        // Un reporte nuevo de la mesa reemplaza al que estuviera esperando.
        await quitarDeLaMesa(envio.mesa);
        await guardarPendiente({
            cliente_id: envio.cliente_id,
            usuario,
            mesa: envio.mesa,
            campos: envio.campos,
            foto: await fotoGuardada(envio.foto),
            guardado_en: new Date().toISOString(),
        });
        await cargarPendientes();
    }

    async function enviar(
        envio: EnvioE14,
    ): Promise<Record<string, string> | null> {
        // Un reporte de esta mesa que esperaba en la cola no debe llegar después y pisar este.
        await esperarSincronizacion();
        // RF-DIA-05: primero queda guardado; si la app se cierra durante el envío, la cola lo manda.
        const resultado = await conEnvioDirecto(envio.cliente_id, async () => {
            await dejarEnCola(envio);

            return enviarE14(envio);
        });

        if (resultado.tipo === 'rechazado') {
            await quitarDeLaMesa(envio.mesa);
            await cargarPendientes();
            mostrarAviso({ tipo: 'error', mensaje: resultado.mensaje });
            // Puede ser un candidato nuevo o una mesa que cambió: trae lo actual.
            void refrescar();

            return resultado.errores;
        }

        if (resultado.tipo === 'ok') {
            await quitarDeLaMesa(envio.mesa);
            avisoEnviada(envio.mesa, resultado.respuesta);
            setVista(null);
            await cargarPendientes();
            void refrescar();

            return null;
        }

        mostrarAviso({
            tipo: resultado.tipo === 'sin_red' ? 'aviso' : 'error',
            mensaje: AVISO_COLA[resultado.tipo],
        });
        setVista(null);

        if (resultado.tipo === 'sesion') {
            router.visit(login.url());
        }

        return null;
    }

    const enCola = [...new Set(pendientes.map((p) => p.mesa))];

    return (
        <>
            <Head title="Mis mesas" />
            {vista === null ? (
                <ListaMesas
                    datos={datos}
                    enCola={enCola}
                    sinSenal={sinSenal}
                    sincronizando={sincronizando}
                    onAbrir={setVista}
                    onReintentar={() => void sincronizarCola()}
                />
            ) : (
                <FormularioE14
                    key={vista}
                    mesa={vista}
                    candidatos={datos.candidatos}
                    enviadaEn={
                        datos.reportes.find((r) => r.mesa === vista)?.hora ??
                        null
                    }
                    enCola={
                        pendientes.findLast((p) => p.mesa === vista) ?? null
                    }
                    onVolver={() => {
                        setVista(null);
                        // Candidatos y mesas al día (el admin pudo cambiarlos).
                        void refrescar();
                    }}
                    onEnviar={enviar}
                />
            )}
        </>
    );
}

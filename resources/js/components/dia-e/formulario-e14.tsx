import { http } from '@inertiajs/core';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import FotoE14 from '@/components/dia-e/foto-e14';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { fotoDe } from '@/lib/cola-offline';
import type { PendienteE14 } from '@/lib/cola-offline';
import { camposVacios, cuadre, nuevoClienteId, validarPrevio } from '@/lib/e14';
import type { CamposE14, EnvioE14 } from '@/lib/e14';
import { horaCorta } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { show as rutaMesa } from '@/routes/mesas';
import type { CandidatoE14, ReportePropio } from '@/types/dia-e';

type Props = {
    mesa: number;
    candidatos: CandidatoE14[];
    /** Hora (ISO) del reporte ya enviado de esta mesa, o null. */
    enviadaEn: string | null;
    /** Reporte de esta mesa guardado en el celular esperando señal. */
    enCola: PendienteE14 | null;
    onVolver: () => void;
    /** Envía (o deja en la cola); devuelve los errores del servidor si lo rechazó. */
    onEnviar: (envio: EnvioE14) => Promise<Record<string, string> | null>;
};

type CampoNumero = Exclude<keyof CamposE14, 'votos' | 'observaciones'>;

const COLORES_CUADRE = {
    parcial: 'bg-neutro-fondo text-texto',
    cuadra: 'bg-ok-fondo text-ok',
    descuadra: 'bg-peligro-fondo text-peligro',
} as const;

const NUMERO = 'h-13 text-[1.15rem] font-bold tabular-nums';

function texto(valor: number | null): string {
    return valor === null ? '' : String(valor);
}

function camposDe(reporte: ReportePropio): CamposE14 {
    return {
        sufragantes: texto(reporte.sufragantes),
        votos_urna: texto(reporte.votos_urna),
        blanco: texto(reporte.blanco),
        nulos: texto(reporte.nulos),
        no_marcados: texto(reporte.no_marcados),
        observaciones: reporte.observaciones ?? '',
        votos: Object.fromEntries(
            reporte.votos.map((v) => [String(v.candidato_id), String(v.votos)]),
        ),
    };
}

/** Formulario E-14 de una mesa (RF-DIA-04): reemplaza la lista dentro de Mis mesas. */
export default function FormularioE14({
    mesa,
    candidatos,
    enviadaEn,
    enCola,
    onVolver,
    onEnviar,
}: Props) {
    const id = useId();
    const [campos, setCampos] = useState<CamposE14>(
        () => enCola?.campos ?? camposVacios(),
    );
    const [foto, setFoto] = useState<Blob | null>(() =>
        fotoDe(enCola?.foto ?? null),
    );
    const [errores, setErrores] = useState<Record<string, string>>({});
    const [enviando, setEnviando] = useState(false);
    // Un envío conserva su identificador mientras no cambie nada: reintentarlo no duplica.
    const clienteId = useRef<string | null>(enCola?.cliente_id ?? null);

    useEffect(() => {
        window.scrollTo(0, 0);
    }, []);

    // El reporte ya enviado, para corregirlo; sin señal se sigue sin él (RF-DIA-04).
    useEffect(() => {
        if (enCola || !enviadaEn) {
            return;
        }

        const control = new AbortController();
        http.getClient()
            .request({
                method: 'get',
                url: rutaMesa.url(mesa),
                headers: { Accept: 'application/json' },
                signal: control.signal,
            })
            .then((respuesta) => {
                const { reporte } = JSON.parse(respuesta.data) as {
                    reporte: ReportePropio | null;
                };

                if (reporte) {
                    setCampos(camposDe(reporte));
                }
            })
            .catch(() => {});

        return () => control.abort();
    }, [mesa, enviadaEn, enCola]);

    function cambiar(cambio: Partial<CamposE14>) {
        clienteId.current = null;
        setCampos((previos) => ({ ...previos, ...cambio }));
    }

    function enfocar(campo: string) {
        document.getElementById(`${id}-${campo}`)?.focus();
    }

    async function enviar(evento: FormEvent) {
        evento.preventDefault();
        const problema = validarPrevio(
            campos,
            candidatos,
            foto !== null || enviadaEn !== null,
        );

        if (problema) {
            setErrores({ [problema.campo]: problema.mensaje });
            enfocar(problema.campo);

            return;
        }

        setErrores({});
        setEnviando(true);
        clienteId.current ??= nuevoClienteId();

        try {
            const rechazos = await onEnviar({
                cliente_id: clienteId.current,
                mesa,
                campos,
                foto,
            });

            if (rechazos) {
                setErrores(rechazos);
                enfocar(Object.keys(rechazos)[0] ?? '');
            }
        } finally {
            setEnviando(false);
        }
    }

    const indicador = cuadre(campos, candidatos);
    const numero = (campo: CampoNumero, etiqueta: string, opcional = false) => (
        <Campo
            id={`${id}-${campo}`}
            etiqueta={etiqueta}
            opcional={opcional}
            error={errores[campo]}
        >
            {(control) => (
                <Input
                    {...control}
                    inputMode="numeric"
                    pattern="[0-9]*"
                    autoComplete="off"
                    maxLength={4}
                    value={campos[campo]}
                    onChange={(e) => cambiar({ [campo]: e.target.value })}
                    className={NUMERO}
                />
            )}
        </Campo>
    );

    return (
        <div className="mx-auto grid max-w-[720px] gap-4">
            <header className="flex items-center gap-2">
                <Button
                    type="button"
                    variant="ghost"
                    className="min-h-11"
                    onClick={onVolver}
                >
                    ‹ Volver
                </Button>
                <h1 className="font-display text-xl font-semibold">
                    Mesa {mesa}
                </h1>
            </header>

            {enCola && (
                <Alert>
                    <AlertDescription>
                        Este reporte está guardado en el celular esperando
                        señal.
                    </AlertDescription>
                </Alert>
            )}
            {!enCola && enviadaEn && (
                <Alert>
                    <AlertDescription>
                        Esta mesa ya fue enviada a las {horaCorta(enviadaEn)}.
                        Si corrige algo, se reemplaza el reporte anterior.
                    </AlertDescription>
                </Alert>
            )}

            <form onSubmit={enviar} noValidate className="grid gap-4">
                <FotoE14
                    foto={foto}
                    hayFotoEnviada={enviadaEn !== null}
                    error={errores.foto}
                    onFoto={(nueva) => {
                        clienteId.current = null;
                        setFoto(nueva);
                        setErrores({});
                    }}
                    onError={(mensaje) => setErrores({ foto: mensaje })}
                />

                <section
                    aria-labelledby={`${id}-votos-titulo`}
                    className="grid gap-4 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                >
                    <h2
                        id={`${id}-votos-titulo`}
                        className="font-display text-lg font-semibold"
                    >
                        2. Votos según el E-14
                    </h2>
                    <div className="grid grid-cols-[repeat(auto-fill,minmax(150px,1fr))] gap-3">
                        {numero(
                            'sufragantes',
                            'Total sufragantes (formulario E-11)',
                            true,
                        )}
                        {numero('votos_urna', 'Total votos en la urna')}
                        {candidatos.map((c) => (
                            <Campo
                                key={c.id}
                                id={`${id}-votos.${c.id}`}
                                etiqueta={c.nombre}
                                error={errores[`votos.${c.id}`]}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        inputMode="numeric"
                                        pattern="[0-9]*"
                                        autoComplete="off"
                                        maxLength={4}
                                        value={campos.votos[c.id] ?? ''}
                                        onChange={(e) =>
                                            cambiar({
                                                votos: {
                                                    ...campos.votos,
                                                    [c.id]: e.target.value,
                                                },
                                            })
                                        }
                                        className={NUMERO}
                                    />
                                )}
                            </Campo>
                        ))}
                        {numero('blanco', 'Votos en blanco')}
                        {numero('nulos', 'Votos nulos')}
                        {numero('no_marcados', 'Votos no marcados')}
                    </div>

                    <p
                        aria-live="polite"
                        className={cn(
                            'rounded-control px-3 py-2 font-semibold',
                            COLORES_CUADRE[indicador.estado],
                        )}
                    >
                        {indicador.texto}
                    </p>

                    <Campo
                        id={`${id}-observaciones`}
                        etiqueta="Observaciones"
                        opcional
                        error={errores.observaciones}
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                maxLength={500}
                                placeholder="Reclamaciones, novedades en la mesa…"
                                value={campos.observaciones}
                                onChange={(e) =>
                                    cambiar({ observaciones: e.target.value })
                                }
                            />
                        )}
                    </Campo>
                </section>

                {[errores.votos, errores.mesa, errores.cliente_id]
                    .filter(Boolean)
                    .map((mensaje) => (
                        <p key={mensaje} role="alert" className="text-peligro">
                            {mensaje}
                        </p>
                    ))}

                <Button
                    type="submit"
                    size="lg"
                    disabled={enviando}
                    className="w-full sm:w-auto sm:justify-self-end"
                >
                    {enviando && <Spinner />}
                    {enviadaEn ? 'Enviar corrección' : 'Enviar reporte'}
                </Button>
            </form>
        </div>
    );
}

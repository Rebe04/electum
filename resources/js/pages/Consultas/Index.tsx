import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Chip from '@/components/chip';
import FormConsulta from '@/components/consultas/form-consulta';
import SelloInterno from '@/components/consultas/sello-interno';
import { Button } from '@/components/ui/button';
import { pestanaRecordada } from '@/lib/consultas';
import { num } from '@/lib/formato';
import { recuperar, show } from '@/routes/consultas';
import { index as usuarios } from '@/routes/usuarios';
import type {
    ConsultaEliminada,
    FilaConsulta,
    PreguntaFormulario,
} from '@/types/consultas';

type Props = {
    consultas: FilaConsulta[];
    /** Eliminadas a las que les llegaron respuestas guardadas (RF-CON-04). */
    eliminadas?: ConsultaEliminada[];
    hay_encuestadores: boolean;
    plantilla: PreguntaFormulario[];
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

// RF-CON-02 · doc 06 §5.15. Solo el administrador (RN-19).
export default function ConsultasIndex({
    consultas,
    eliminadas = [],
    hay_encuestadores,
    plantilla,
}: Props) {
    const [nueva, setNueva] = useState(false);
    // El candidato ve los resultados, sin crear ni configurar consultas (RN-23).
    const lectura = usePage().props.auth.can['solo-lectura'] === true;
    // Abre otra consulta en la última pestaña usada (comodidad de este navegador).
    const [pestana] = useState(pestanaRecordada);

    return (
        <>
            <Head title="Consultas internas" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="grid gap-2">
                        <SelloInterno />
                        <h1 className="font-semibold">Consultas internas</h1>
                    </div>
                    {!lectura && (
                        <Button
                            className="bg-consulta text-white hover:bg-consulta/90"
                            onClick={() => setNueva(true)}
                        >
                            + Nueva consulta
                        </Button>
                    )}
                </div>

                <p className="rounded-lg bg-consulta-fondo p-3 text-sm text-texto">
                    Consultas internas de la campaña: anónimas (sin nombre,
                    cédula, teléfono ni GPS). Solo el administrador y el
                    candidato ven los resultados. Uso interno: no se publican.
                </p>

                {!hay_encuestadores && !lectura && (
                    <p
                        role="note"
                        className="rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                    >
                        Aún no hay encuestadores. Créelos en{' '}
                        <Link href={usuarios.url()} className="underline">
                            Usuarios
                        </Link>{' '}
                        con el rol "Encuestador".
                    </p>
                )}

                {!lectura &&
                    eliminadas.map((e) => (
                        <div
                            key={e.id}
                            role="note"
                            className="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                        >
                            <p>
                                Llegaron {num(e.por_revisar)} respuesta(s) de la
                                consulta eliminada "{e.nombre}".
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(recuperar.url(e.id))}
                            >
                                Restaurar consulta
                            </Button>
                        </div>
                    ))}

                {consultas.length === 0 ? (
                    <p className={`${tarjeta} text-suave`}>
                        Todavía no hay consultas.
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {consultas.map((c) => (
                            <li
                                key={c.id}
                                className={`${tarjeta} flex flex-wrap items-center justify-between gap-3`}
                            >
                                <div className="grid gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <h2 className="font-semibold">
                                            {c.nombre}
                                        </h2>
                                        <Chip
                                            variante={
                                                c.estado === 'abierta'
                                                    ? 'ok'
                                                    : 'sinmesa'
                                            }
                                        >
                                            {c.estado === 'abierta'
                                                ? 'Abierta'
                                                : 'Cerrada'}
                                        </Chip>
                                    </div>
                                    <p className="text-sm text-suave">
                                        {num(c.recibidas)} de {num(c.meta)}{' '}
                                        consultas · {num(c.encuestadores)}{' '}
                                        encuestador(es) · {num(c.preguntas)}{' '}
                                        pregunta(s) · Creada {c.creada}
                                    </p>
                                    {!lectura && c.por_revisar > 0 && (
                                        <p className="text-sm font-semibold text-alerta">
                                            {num(c.por_revisar)} por revisar
                                        </p>
                                    )}
                                </div>
                                <Button asChild variant="outline">
                                    <Link
                                        href={show.url(c.id, {
                                            query: { pestana },
                                        })}
                                    >
                                        Abrir
                                    </Link>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {nueva && (
                <FormConsulta
                    plantilla={plantilla}
                    onCerrar={() => setNueva(false)}
                />
            )}
        </>
    );
}

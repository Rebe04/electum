import { Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Chip from '@/components/chip';
import FormConsulta from '@/components/consultas/form-consulta';
import SelloInterno from '@/components/consultas/sello-interno';
import { Button } from '@/components/ui/button';
import { pestanaRecordada } from '@/lib/consultas';
import { num } from '@/lib/formato';
import { show } from '@/routes/consultas';
import { index as usuarios } from '@/routes/usuarios';
import type { FilaConsulta, OpcionesIniciales } from '@/types/consultas';

type Props = {
    consultas: FilaConsulta[];
    hay_encuestadores: boolean;
    iniciales: OpcionesIniciales;
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

// RF-CON-02 · doc 06 §5.15. Solo el administrador (RN-19).
export default function ConsultasIndex({
    consultas,
    hay_encuestadores,
    iniciales,
}: Props) {
    const [nueva, setNueva] = useState(false);
    // El candidato ve los resultados, sin crear ni configurar consultas (RN-23).
    const lectura = usePage().props.auth.can['solo-lectura'] === true;
    // Abre otra consulta en la última pestaña usada (comodidad de este navegador).
    const [pestana] = useState(pestanaRecordada);

    return (
        <>
            <Head title="Consultas de intención de voto" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div className="grid gap-2">
                        <SelloInterno />
                        <h1 className="font-semibold">
                            Consultas de intención de voto
                        </h1>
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
                    cédula, teléfono ni GPS), con rango de edad. Solo el
                    administrador y el candidato ven los resultados. Uso
                    interno: no se publican.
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
                                        encuestador(es) · Creada {c.creada}
                                    </p>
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
                    iniciales={iniciales}
                    onCerrar={() => setNueva(false)}
                />
            )}
        </>
    );
}

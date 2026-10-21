import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import BotonDescarga from '@/components/boton-descarga';
import Campo from '@/components/campo';
import Kpi from '@/components/kpi';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { num } from '@/lib/formato';
import { index as agenda, informe } from '@/routes/agenda';
import { excel } from '@/routes/agenda/informe';

type FilaResponsable = {
    id: number | null;
    responsable: string;
    rol: string | null;
    eventos: number;
    realizadas: number;
    canceladas: number;
    pendientes: number;
    reprogramaciones: number;
    asistentes: number;
    ultimo: string | null;
};

type Props = {
    filtros: { desde: string | null; hasta: string | null };
    cifras: {
        eventos: number;
        realizadas: number;
        canceladas: number;
        asistentes: number;
    };
    responsables: FilaResponsable[];
    sin_programar: { codigo: string; nombre: string; rol: string }[];
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** Solo las fechas con valor, para la URL. */
function consulta(filtros: Record<string, string | null>) {
    return Object.fromEntries(
        Object.entries(filtros).filter(([, v]) => v !== null && v !== ''),
    );
}

// RF-AGE-09: informe de la agenda por responsable, quién no ha programado y el Excel (admin).
export default function AgendaInforme({
    filtros,
    cifras,
    responsables,
    sin_programar,
}: Props) {
    const [desde, setDesde] = useState(filtros.desde ?? '');
    const [hasta, setHasta] = useState(filtros.hasta ?? '');
    // "Hasta" antes de "Desde" vuelve con el error en Hasta (RF-AGE-09).
    const { errors } = usePage().props;

    function filtrar(e: FormEvent) {
        e.preventDefault();
        router.get(informe.url(), consulta({ desde, hasta }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title="Informe de la agenda" />

            <div className="grid gap-4">
                <Link
                    href={agenda.url()}
                    className="text-sm font-semibold text-primario"
                >
                    ‹ Agenda
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-semibold">Informe de la agenda</h1>
                    <BotonDescarga
                        href={excel.url({ query: consulta(filtros) })}
                    >
                        Descargar Excel
                    </BotonDescarga>
                </div>

                <form
                    onSubmit={filtrar}
                    aria-label="Filtros"
                    className={`${tarjeta} grid grid-cols-2 gap-3 sm:grid-cols-3`}
                >
                    <Campo id="informe-desde" etiqueta="Desde">
                        {(control) => (
                            <Input
                                {...control}
                                type="date"
                                value={desde}
                                onChange={(e) => setDesde(e.target.value)}
                            />
                        )}
                    </Campo>
                    <Campo
                        id="informe-hasta"
                        etiqueta="Hasta"
                        error={errors.hasta}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="date"
                                value={hasta}
                                onChange={(e) => setHasta(e.target.value)}
                            />
                        )}
                    </Campo>
                    <Button
                        type="submit"
                        className="col-span-2 self-end sm:col-span-1"
                    >
                        Filtrar
                    </Button>
                </form>

                <section
                    aria-label="Cifras"
                    className="grid grid-cols-2 gap-2 sm:grid-cols-4 sm:gap-3"
                >
                    <Kpi valor={cifras.eventos} texto="Eventos" />
                    <Kpi valor={cifras.realizadas} texto="Realizadas" />
                    <Kpi valor={cifras.canceladas} texto="Canceladas" />
                    <Kpi valor={cifras.asistentes} texto="Asistentes reales" />
                </section>

                <section
                    aria-labelledby="titulo-responsables"
                    className={`${tarjeta} grid gap-3`}
                >
                    <h2 id="titulo-responsables" className="font-semibold">
                        Por responsable
                    </h2>
                    {responsables.length === 0 ? (
                        <p className="text-sm text-suave">
                            No hay eventos en estas fechas.
                        </p>
                    ) : (
                        <div
                            className="-mx-3 overflow-x-auto px-3"
                            role="region"
                            aria-label="Tabla por responsable"
                            tabIndex={0}
                        >
                            <table className="w-full min-w-[640px] text-sm">
                                <thead>
                                    <tr className="text-left text-suave">
                                        <th className="py-2 pr-2 font-semibold">
                                            Responsable
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Eventos
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Realizadas
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Canceladas
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Pendientes
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Reprogramaciones
                                        </th>
                                        <th className="px-2 text-right font-semibold">
                                            Asistentes
                                        </th>
                                        <th className="pl-2 font-semibold">
                                            Último
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {responsables.map((f) => (
                                        <tr
                                            key={f.id ?? 'sin'}
                                            className="border-t border-borde"
                                        >
                                            <td className="py-2 pr-2">
                                                {f.responsable}
                                                {f.rol && (
                                                    <span className="text-suave">
                                                        {' '}
                                                        · {f.rol}
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.eventos)}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.realizadas)}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.canceladas)}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.pendientes)}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.reprogramaciones)}
                                            </td>
                                            <td className="px-2 text-right tabular-nums">
                                                {num(f.asistentes)}
                                            </td>
                                            <td className="pl-2 tabular-nums">
                                                {f.ultimo ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section
                    aria-labelledby="titulo-sin-programar"
                    className={`${tarjeta} grid gap-2`}
                >
                    <h2 id="titulo-sin-programar" className="font-semibold">
                        Sin programar ({num(sin_programar.length)})
                    </h2>
                    <p className="text-sm text-suave">
                        Líderes y coordinadores activos que no son responsables
                        de ningún evento en estas fechas.
                    </p>
                    {sin_programar.length > 0 && (
                        <ul className="grid gap-1 text-sm sm:grid-cols-2">
                            {sin_programar.map((u) => (
                                <li key={u.codigo}>
                                    {u.codigo} · {u.nombre}{' '}
                                    <span className="text-suave">
                                        · {u.rol}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}

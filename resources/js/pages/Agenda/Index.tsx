import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import {
    CancelarEvento,
    CerrarEvento,
    ReprogramarEvento,
} from '@/components/agenda/acciones-evento';
import { ChipsEstado, ChipTipo } from '@/components/agenda/chips-evento';
import DetalleEvento from '@/components/agenda/detalle-evento';
import type { AccionEvento } from '@/components/agenda/detalle-evento';
import FormEvento from '@/components/agenda/form-evento';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { ajustes, index, informe } from '@/routes/agenda';
import type { EventoAgenda, Responsable } from '@/types/agenda';

type Props = {
    /** Lunes de la semana (AAAA-MM-DD local). */
    lunes: string;
    hoy: string;
    eventos: EventoAgenda[];
    responsables: Responsable[];
    puede: { gestionar: boolean; informe: boolean; ajustes: boolean };
    /** Interruptor de la campaña (solo admin, RF-AGE-08). */
    recordatorios: boolean | null;
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** AAAA-MM-DD + n días, sin zonas horarias (las fechas ya son locales). */
function sumarDias(fecha: string, dias: number): string {
    const [a, m, d] = fecha.split('-').map(Number);
    const resultado = new Date(Date.UTC(a, m - 1, d + dias));

    return resultado.toISOString().slice(0, 10);
}

function nombreDia(fecha: string): string {
    const [a, m, d] = fecha.split('-').map(Number);
    const texto = new Intl.DateTimeFormat('es-CO', {
        weekday: 'long',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(a, m - 1, d)));

    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

function rango(lunes: string): string {
    const formato = (fecha: string, opciones: Intl.DateTimeFormatOptions) => {
        const [a, m, d] = fecha.split('-').map(Number);

        return new Intl.DateTimeFormat('es-CO', {
            ...opciones,
            timeZone: 'UTC',
        }).format(new Date(Date.UTC(a, m - 1, d)));
    };
    const domingo = sumarDias(lunes, 6);

    return `${formato(lunes, { day: 'numeric', month: 'long' })} al ${formato(domingo, { day: 'numeric', month: 'long', year: 'numeric' })}`;
}

type Abierto =
    | { tipo: 'nuevo' }
    | { tipo: 'detalle'; evento: EventoAgenda }
    | { tipo: AccionEvento; evento: EventoAgenda };

// RF-AGE-02…08: la semana de la agenda del candidato, con sus eventos y acciones.
export default function AgendaIndex({
    lunes,
    hoy,
    eventos,
    responsables,
    puede,
    recordatorios,
}: Props) {
    const [abierto, setAbierto] = useState<Abierto | null>(null);
    const dias = Array.from({ length: 7 }, (_, i) => sumarDias(lunes, i));
    const cerrar = () => setAbierto(null);

    function cambiarRecordatorios(activos: boolean) {
        router.put(
            ajustes.url(),
            { recordatorios: activos },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Agenda" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="grid gap-1">
                        <h1 className="font-semibold">Agenda</h1>
                        <p className="text-sm text-suave">
                            Reuniones y eventos del candidato. Lo que se
                            programa aquí solo lo ven la coordinación de agenda
                            y el administrador.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {puede.informe && (
                            <Button asChild variant="outline">
                                <Link href={informe.url()}>Informe</Link>
                            </Button>
                        )}
                        {puede.gestionar && (
                            <Button
                                onClick={() => setAbierto({ tipo: 'nuevo' })}
                            >
                                + Nuevo evento
                            </Button>
                        )}
                    </div>
                </div>

                {puede.ajustes && recordatorios !== null && (
                    <section
                        aria-label="Ajustes de la agenda"
                        className={cn(tarjeta, 'grid gap-1')}
                    >
                        <div className="flex items-center gap-3">
                            <Checkbox
                                id="agenda-recordatorios"
                                checked={recordatorios}
                                onCheckedChange={(v) =>
                                    cambiarRecordatorios(v === true)
                                }
                            />
                            <Label htmlFor="agenda-recordatorios">
                                Enviar recordatorios por correo
                            </Label>
                        </div>
                        <p className="text-sm text-suave">
                            Llegan a los coordinadores de agenda y al candidato,
                            si tienen correo y no se salieron en Mi cuenta.
                        </p>
                    </section>
                )}

                <nav
                    aria-label="Semana"
                    className="flex flex-wrap items-center justify-between gap-2"
                >
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <Link
                                href={index.url({
                                    query: { semana: sumarDias(lunes, -7) },
                                })}
                                aria-label="Semana anterior"
                                preserveScroll
                            >
                                ‹ Anterior
                            </Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link href={index.url()}>Esta semana</Link>
                        </Button>
                        <Button asChild variant="outline">
                            <Link
                                href={index.url({
                                    query: { semana: sumarDias(lunes, 7) },
                                })}
                                aria-label="Semana siguiente"
                                preserveScroll
                            >
                                Siguiente ›
                            </Link>
                        </Button>
                    </div>
                    <p className="font-semibold">{rango(lunes)}</p>
                </nav>

                <ol className="grid gap-3 lg:grid-cols-7 lg:gap-2">
                    {dias.map((dia) => {
                        const delDia = eventos.filter((e) => e.fecha === dia);

                        return (
                            <li
                                key={dia}
                                aria-label={nombreDia(dia)}
                                className={cn(
                                    tarjeta,
                                    'grid content-start gap-2 lg:min-h-48',
                                    dia === hoy && 'ring-2 ring-primario',
                                )}
                            >
                                <h2 className="text-sm font-semibold">
                                    {nombreDia(dia)}
                                </h2>
                                {delDia.length === 0 ? (
                                    <p className="text-sm text-suave">
                                        Sin eventos
                                    </p>
                                ) : (
                                    delDia.map((evento) => (
                                        <button
                                            key={evento.id}
                                            type="button"
                                            onClick={() =>
                                                setAbierto({
                                                    tipo: 'detalle',
                                                    evento,
                                                })
                                            }
                                            className={cn(
                                                'grid min-h-11 gap-1 rounded-control border border-borde p-2 text-left hover:bg-info-fondo',
                                            )}
                                        >
                                            <span className="text-sm font-semibold tabular-nums">
                                                {evento.hora_inicio}
                                                {evento.hora_fin &&
                                                    `–${evento.hora_fin}`}
                                            </span>
                                            <span
                                                className={cn(
                                                    'font-semibold',
                                                    evento.estado ===
                                                        'cancelada' &&
                                                        'line-through',
                                                )}
                                            >
                                                {evento.titulo}
                                            </span>
                                            <span className="text-sm text-suave">
                                                {evento.lugar}
                                            </span>
                                            {evento.responsable && (
                                                <span className="text-sm text-suave">
                                                    {evento.responsable.nombre}
                                                </span>
                                            )}
                                            <span className="flex flex-wrap gap-1">
                                                <ChipTipo tipo={evento.tipo} />
                                                <ChipsEstado evento={evento} />
                                            </span>
                                        </button>
                                    ))
                                )}
                            </li>
                        );
                    })}
                </ol>
            </div>

            {abierto?.tipo === 'nuevo' && (
                <FormEvento
                    evento={null}
                    responsables={responsables}
                    hoy={hoy}
                    onCerrar={cerrar}
                />
            )}
            {abierto?.tipo === 'detalle' && (
                <DetalleEvento
                    evento={abierto.evento}
                    gestionar={puede.gestionar}
                    onCerrar={cerrar}
                    onAccion={(accion) =>
                        setAbierto({ tipo: accion, evento: abierto.evento })
                    }
                />
            )}
            {abierto?.tipo === 'editar' && (
                <FormEvento
                    evento={abierto.evento}
                    responsables={responsables}
                    hoy={hoy}
                    onCerrar={cerrar}
                />
            )}
            {abierto?.tipo === 'reprogramar' && (
                <ReprogramarEvento
                    evento={abierto.evento}
                    hoy={hoy}
                    onCerrar={cerrar}
                />
            )}
            {abierto?.tipo === 'realizado' && (
                <CerrarEvento evento={abierto.evento} onCerrar={cerrar} />
            )}
            {abierto?.tipo === 'cancelar' && (
                <CancelarEvento evento={abierto.evento} onCerrar={cerrar} />
            )}
        </>
    );
}

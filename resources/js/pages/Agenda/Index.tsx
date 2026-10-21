import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronUp,
} from 'lucide-react';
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
import MesAgenda from '@/components/agenda/mes-agenda';
import MiniMes from '@/components/agenda/mini-mes';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useEsPantallaAncha } from '@/hooks/use-es-escritorio';
import {
    mesDe,
    nombreDia,
    nombreMes,
    rangoSemana,
    sumarDias,
    sumarMeses,
} from '@/lib/fechas-agenda';
import { cn } from '@/lib/utils';
import { ajustes, index, informe } from '@/routes/agenda';
import type {
    CalendarioAgenda,
    EventoAgenda,
    Responsable,
} from '@/types/agenda';

type Props = {
    /** `mes` = cuadrícula del mes (desde 1024 px); en el celular, el mes desplegado. */
    vista: 'semana' | 'mes';
    /** Lunes de la semana (AAAA-MM-DD local). */
    lunes: string;
    hoy: string;
    eventos: EventoAgenda[];
    calendario: CalendarioAgenda;
    responsables: Responsable[];
    puede: { gestionar: boolean; informe: boolean; ajustes: boolean };
    /** Interruptor de la campaña (solo admin, RF-AGE-08). */
    recordatorios: boolean | null;
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

type Abierto =
    | { tipo: 'nuevo' }
    | { tipo: 'detalle'; evento: EventoAgenda }
    | { tipo: AccionEvento; evento: EventoAgenda };

/** La semana que empieza en `lunes`, con el mes de su jueves (el que más días tiene). */
function semana(lunes: string) {
    return index.url({
        query: { semana: lunes, mes: mesDe(sumarDias(lunes, 3)) },
    });
}

function mes(mes?: string) {
    return index.url({ query: mes ? { vista: 'mes', mes } : { vista: 'mes' } });
}

// RF-AGE-02…08: la agenda del candidato por semana o por mes, con sus eventos y acciones.
export default function AgendaIndex({
    vista,
    lunes,
    hoy,
    eventos,
    calendario,
    responsables,
    puede,
    recordatorios,
}: Props) {
    const [abierto, setAbierto] = useState<Abierto | null>(null);
    // En el celular el mes se despliega sobre la semana; abre desplegado si se pidió el mes.
    const [mesAbierto, setMesAbierto] = useState(vista === 'mes');
    const ancha = useEsPantallaAncha();
    const verMes = ancha && vista === 'mes';
    const dias = Array.from({ length: 7 }, (_, i) => sumarDias(lunes, i));
    const cerrar = () => setAbierto(null);
    const abrir = (evento: EventoAgenda) =>
        setAbierto({ tipo: 'detalle', evento });

    function cambiarMes(nuevo: string) {
        router.get(
            index.url({ query: { semana: lunes, mes: nuevo } }),
            {},
            { only: ['calendario'], preserveState: true, preserveScroll: true },
        );
    }

    function elegirDia(dia: string) {
        setMesAbierto(false);
        router.get(
            index.url({ query: { semana: dia } }),
            {},
            { preserveScroll: true },
        );
    }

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

                {ancha ? (
                    <nav aria-label="Vista" className="flex gap-2">
                        <Button
                            asChild
                            variant={verMes ? 'outline' : 'default'}
                        >
                            <Link
                                href={
                                    verMes
                                        ? semana(
                                              calendario.mes === mesDe(hoy)
                                                  ? hoy
                                                  : `${calendario.mes}-01`,
                                          )
                                        : semana(lunes)
                                }
                                aria-current={verMes ? undefined : 'page'}
                            >
                                Semana
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant={verMes ? 'default' : 'outline'}
                        >
                            <Link
                                href={mes(calendario.mes)}
                                aria-current={verMes ? 'page' : undefined}
                            >
                                Mes
                            </Link>
                        </Button>
                    </nav>
                ) : (
                    <section
                        aria-label="Mes"
                        className={cn(tarjeta, 'grid gap-2')}
                    >
                        <div className="flex items-center justify-between gap-2">
                            <button
                                type="button"
                                onClick={() => setMesAbierto((v) => !v)}
                                aria-expanded={mesAbierto}
                                aria-controls="agenda-mini-mes"
                                className="flex min-h-11 items-center gap-1 text-lg font-semibold"
                            >
                                {nombreMes(calendario.mes)}
                                {mesAbierto ? (
                                    <ChevronUp
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                ) : (
                                    <ChevronDown
                                        aria-hidden="true"
                                        className="size-5"
                                    />
                                )}
                            </button>
                            {mesAbierto && (
                                <div className="flex gap-1">
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label="Mes anterior"
                                        onClick={() =>
                                            cambiarMes(
                                                sumarMeses(calendario.mes, -1),
                                            )
                                        }
                                    >
                                        <ChevronLeft aria-hidden="true" />
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="icon"
                                        aria-label="Mes siguiente"
                                        onClick={() =>
                                            cambiarMes(
                                                sumarMeses(calendario.mes, 1),
                                            )
                                        }
                                    >
                                        <ChevronRight aria-hidden="true" />
                                    </Button>
                                </div>
                            )}
                        </div>
                        {mesAbierto && (
                            <div id="agenda-mini-mes">
                                <MiniMes
                                    calendario={calendario}
                                    hoy={hoy}
                                    lunes={lunes}
                                    onElegir={elegirDia}
                                />
                            </div>
                        )}
                    </section>
                )}

                {verMes ? (
                    <>
                        <nav
                            aria-label="Mes"
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <Link
                                        href={mes(
                                            sumarMeses(calendario.mes, -1),
                                        )}
                                        aria-label="Mes anterior"
                                    >
                                        ‹ Anterior
                                    </Link>
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href={mes()}>Este mes</Link>
                                </Button>
                                <Button asChild variant="outline">
                                    <Link
                                        href={mes(
                                            sumarMeses(calendario.mes, 1),
                                        )}
                                        aria-label="Mes siguiente"
                                    >
                                        Siguiente ›
                                    </Link>
                                </Button>
                            </div>
                            <h2 className="font-semibold">
                                {nombreMes(calendario.mes)}
                            </h2>
                        </nav>
                        <MesAgenda
                            calendario={calendario}
                            hoy={hoy}
                            onAbrir={abrir}
                        />
                    </>
                ) : (
                    <>
                        <nav
                            aria-label="Semana"
                            className="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline">
                                    <Link
                                        href={semana(sumarDias(lunes, -7))}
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
                                        href={semana(sumarDias(lunes, 7))}
                                        aria-label="Semana siguiente"
                                        preserveScroll
                                    >
                                        Siguiente ›
                                    </Link>
                                </Button>
                            </div>
                            <p className="font-semibold">
                                {rangoSemana(lunes)}
                            </p>
                        </nav>

                        <ol className="grid gap-3 lg:grid-cols-7 lg:gap-2">
                            {dias.map((dia) => {
                                const delDia = eventos.filter(
                                    (e) => e.fecha === dia,
                                );

                                return (
                                    <li
                                        key={dia}
                                        aria-label={nombreDia(dia)}
                                        className={cn(
                                            tarjeta,
                                            'grid content-start gap-2 lg:min-h-48',
                                            dia === hoy &&
                                                'ring-2 ring-primario',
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
                                                        abrir(evento)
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
                                                            {
                                                                evento
                                                                    .responsable
                                                                    .nombre
                                                            }
                                                        </span>
                                                    )}
                                                    <span className="flex flex-wrap gap-1">
                                                        <ChipTipo
                                                            tipo={evento.tipo}
                                                        />
                                                        <ChipsEstado
                                                            evento={evento}
                                                        />
                                                    </span>
                                                </button>
                                            ))
                                        )}
                                    </li>
                                );
                            })}
                        </ol>
                    </>
                )}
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

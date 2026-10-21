import { Link } from '@inertiajs/react';
import { COLOR_TIPO } from '@/components/agenda/chips-evento';
import {
    DIAS_SEMANA_CORTOS,
    diasEntre,
    fechaLarga,
    mesDe,
} from '@/lib/fechas-agenda';
import { cn } from '@/lib/utils';
import { index } from '@/routes/agenda';
import type { CalendarioAgenda, EventoAgenda } from '@/types/agenda';

/** Eventos que caben en cada día; el resto se resume en "+n más". */
const POR_DIA = 3;

type Props = {
    calendario: CalendarioAgenda;
    hoy: string;
    onAbrir: (evento: EventoAgenda) => void;
};

/**
 * El mes en cuadrícula, de lunes a domingo (RF-AGE-02, desde 1024 px): hasta 3 eventos por día
 * con el color de su tipo. El número del día y "+n más" abren su semana; un evento, su detalle.
 */
export default function MesAgenda({ calendario, hoy, onAbrir }: Props) {
    const dias = diasEntre(calendario.desde, calendario.hasta);
    const semanas = Array.from({ length: dias.length / 7 }, (_, i) =>
        dias.slice(i * 7, i * 7 + 7),
    );
    const semanaDe = (dia: string) => index.url({ query: { semana: dia } });

    return (
        <table className="w-full table-fixed border-collapse overflow-hidden rounded-tarjeta bg-superficie shadow-tarjeta">
            <thead>
                <tr>
                    {DIAS_SEMANA_CORTOS.map((dia) => (
                        <th
                            key={dia}
                            scope="col"
                            className="border-b border-borde py-2 text-sm font-semibold text-suave"
                        >
                            {dia}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {semanas.map((semana) => (
                    <tr key={semana[0]}>
                        {semana.map((dia) => {
                            const delDia = calendario.eventos.filter(
                                (e) => e.fecha === dia,
                            );
                            const otroMes = mesDe(dia) !== calendario.mes;
                            const resto = delDia.length - POR_DIA;

                            return (
                                <td
                                    key={dia}
                                    className={cn(
                                        'h-32 border border-borde p-1 align-top',
                                        otroMes && 'bg-fondo',
                                    )}
                                >
                                    <div className="grid gap-1">
                                        <Link
                                            href={semanaDe(dia)}
                                            aria-label={`Ver la semana del ${fechaLarga(dia)}`}
                                            className={cn(
                                                'flex size-8 items-center justify-center rounded-full text-sm font-semibold tabular-nums hover:bg-info-fondo',
                                                otroMes && 'text-suave',
                                                dia === hoy &&
                                                    'bg-primario text-white hover:bg-primario',
                                            )}
                                        >
                                            {Number(dia.slice(8))}
                                        </Link>
                                        {delDia.slice(0, POR_DIA).map((e) => (
                                            <button
                                                key={e.id}
                                                type="button"
                                                onClick={() => onAbrir(e)}
                                                className={cn(
                                                    'truncate rounded-control px-1.5 py-0.5 text-left text-xs font-semibold',
                                                    COLOR_TIPO[e.tipo],
                                                    e.estado === 'cancelada' &&
                                                        'line-through',
                                                )}
                                            >
                                                <span className="tabular-nums">
                                                    {e.hora_inicio}
                                                </span>{' '}
                                                {e.titulo}
                                            </button>
                                        ))}
                                        {resto > 0 && (
                                            <Link
                                                href={semanaDe(dia)}
                                                className="px-1.5 text-xs font-semibold text-suave hover:underline"
                                            >
                                                +{resto} más
                                            </Link>
                                        )}
                                    </div>
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

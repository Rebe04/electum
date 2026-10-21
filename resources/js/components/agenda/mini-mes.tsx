import {
    DIAS_SEMANA,
    diasEntre,
    fechaLarga,
    mesDe,
    sumarDias,
} from '@/lib/fechas-agenda';
import { cn } from '@/lib/utils';
import type { CalendarioAgenda } from '@/types/agenda';

/** Como el calendario del teléfono: un punto por evento, hasta 3. */
const MAXIMO_PUNTOS = 3;

type Props = {
    calendario: CalendarioAgenda;
    hoy: string;
    /** Lunes de la semana que se ve debajo (se marca en el mes). */
    lunes: string;
    onElegir: (dia: string) => void;
};

/**
 * El mes desplegable del celular (RF-AGE-02): cada día con un punto por evento (los cancelados no
 * cuentan), hoy resaltado y la semana que se ve marcada. Tocar un día abre su semana.
 */
export default function MiniMes({ calendario, hoy, lunes, onElegir }: Props) {
    const dias = diasEntre(calendario.desde, calendario.hasta);
    const domingo = sumarDias(lunes, 6);
    const cuantos = new Map<string, number>();

    for (const evento of calendario.eventos) {
        if (evento.estado !== 'cancelada') {
            cuantos.set(evento.fecha, (cuantos.get(evento.fecha) ?? 0) + 1);
        }
    }

    return (
        <div className="grid grid-cols-7 gap-y-1 text-center">
            {DIAS_SEMANA.map((inicial, i) => (
                <span
                    key={i}
                    aria-hidden="true"
                    className="py-1 text-xs font-semibold text-suave"
                >
                    {inicial}
                </span>
            ))}
            {dias.map((dia) => {
                const n = cuantos.get(dia) ?? 0;
                const enSemana = dia >= lunes && dia <= domingo;

                return (
                    <button
                        key={dia}
                        type="button"
                        onClick={() => onElegir(dia)}
                        aria-label={`${fechaLarga(dia)}: ${n === 0 ? 'sin eventos' : n === 1 ? '1 evento' : `${n} eventos`}`}
                        aria-current={dia === hoy ? 'date' : undefined}
                        className={cn(
                            'grid min-h-12 content-start justify-items-center gap-1 py-1',
                            enSemana && 'bg-info-fondo',
                            enSemana && dia === lunes && 'rounded-l-control',
                            enSemana && dia === domingo && 'rounded-r-control',
                        )}
                    >
                        <span
                            className={cn(
                                'flex size-8 items-center justify-center rounded-full text-sm tabular-nums',
                                mesDe(dia) !== calendario.mes && 'text-suave',
                                dia === hoy &&
                                    'bg-primario font-semibold text-white',
                            )}
                        >
                            {Number(dia.slice(8))}
                        </span>
                        <span aria-hidden="true" className="flex h-1.5 gap-0.5">
                            {Array.from(
                                { length: Math.min(n, MAXIMO_PUNTOS) },
                                (_, i) => (
                                    <span
                                        key={i}
                                        className="size-1.5 rounded-full bg-primario"
                                    />
                                ),
                            )}
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

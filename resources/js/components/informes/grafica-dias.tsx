import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import type { DiaRegistros } from '@/types/informes';

const ANCHO = 640;
const ALTO = 200;
/** Espacio arriba para el valor de las barras y abajo para las fechas. */
const ARRIBA = 18;
const ABAJO = 20;
const PASO = ANCHO / 30;

/** "AAAA-MM-DD" → "dd/mm". */
const corta = (fecha: string) => `${fecha.slice(8, 10)}/${fecha.slice(5, 7)}`;

/**
 * Registros por día de los últimos 30 días (RF-INF-02, doc 06 §4): barras en azul y hoy en
 * índigo, fecha cada 5 días (contando desde hoy hacia atrás), valor sobre los máximos y el último,
 * y `<title>` por barra.
 */
export default function GraficaDias({ dias }: { dias: DiaRegistros[] }) {
    const maximo = Math.max(1, ...dias.map((d) => d.registros));
    const mayor = Math.max(...dias.map((d) => d.registros));
    const util = ALTO - ARRIBA - ABAJO;

    return (
        <svg
            viewBox={`0 0 ${ANCHO} ${ALTO}`}
            role="img"
            aria-label="Registros por día (últimos 30 días)"
            className="h-auto w-full"
        >
            {dias.map((dia, i) => {
                const alto = (dia.registros / maximo) * util;
                const x = i * PASO + 2;
                const y = ARRIBA + util - alto;
                const ultimo = i === dias.length - 1;
                const etiqueta = (dias.length - 1 - i) % 5 === 0;
                const valor =
                    dia.registros > 0 && (ultimo || dia.registros === mayor);

                return (
                    <g key={dia.fecha}>
                        <rect
                            x={x}
                            y={y}
                            width={PASO - 4}
                            height={Math.max(alto, dia.registros > 0 ? 1 : 0)}
                            rx={2}
                            className={cn(
                                ultimo ? 'fill-indigo' : 'fill-primario',
                            )}
                        >
                            <title>{`${dia.fecha}: ${num(dia.registros)}`}</title>
                        </rect>
                        {valor && (
                            <text
                                x={x + (PASO - 4) / 2}
                                y={y - 4}
                                textAnchor="middle"
                                className="fill-texto text-[11px]"
                            >
                                {num(dia.registros)}
                            </text>
                        )}
                        {etiqueta && (
                            <text
                                x={x + (PASO - 4) / 2}
                                y={ALTO - 6}
                                textAnchor="middle"
                                className="fill-suave text-[11px]"
                            >
                                {corta(dia.fecha)}
                            </text>
                        )}
                    </g>
                );
            })}
        </svg>
    );
}

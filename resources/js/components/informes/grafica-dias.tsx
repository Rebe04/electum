import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import type { DiaRegistros } from '@/types/informes';

const ANCHO = 640;
const ALTO = 200;
/** Espacio arriba para el valor de las barras y abajo para las fechas. */
const ARRIBA = 26;
const ABAJO = 28;
/**
 * Letra en unidades del dibujo: a 360 px el SVG se ve a la mitad, así que 20 se lee como ~10 px.
 * Va por `style` de React (CSSOM, permitido por la CSP).
 */
const LETRA = { fontSize: 20 };
/** Las barras no pasan de este ancho aunque haya pocos días. */
const BARRA_MAXIMA = 48;

/** "AAAA-MM-DD" → "dd/mm". */
const corta = (fecha: string) => `${fecha.slice(8, 10)}/${fecha.slice(5, 7)}`;

/** Cada cuántos días va la fecha: todas con una semana, día por medio con dos y cada 5 con un mes. */
const cadaCuanto = (dias: number) => (dias <= 7 ? 1 : dias <= 14 ? 2 : 5);

type Props = {
    dias: DiaRegistros[];
    /** Línea punteada del promedio del período (RF-INF-06); el texto va fuera de la gráfica. */
    promedio?: number;
};

/**
 * Registros por día (RF-INF-02, RF-INF-06, doc 06 §4): barras en azul y hoy en índigo, fecha cada
 * tantos días (contando desde hoy hacia atrás), valor sobre los máximos y el último, y `<title>`
 * por barra.
 */
export default function GraficaDias({ dias, promedio }: Props) {
    const paso = ANCHO / Math.max(1, dias.length);
    const ancho = Math.min(paso - 4, BARRA_MAXIMA);
    const cada = cadaCuanto(dias.length);
    const maximo = Math.max(1, promedio ?? 0, ...dias.map((d) => d.registros));
    const mayor = Math.max(...dias.map((d) => d.registros));
    const util = ALTO - ARRIBA - ABAJO;
    const total = dias.reduce((suma, d) => suma + d.registros, 0);
    const pico = dias.find((d) => d.registros === mayor && mayor > 0);

    return (
        <>
            <svg
                viewBox={`0 0 ${ANCHO} ${ALTO}`}
                role="img"
                aria-label={`Registros por día (últimos ${dias.length} días)`}
                className="h-auto w-full"
            >
                {dias.map((dia, i) => {
                    const alto = (dia.registros / maximo) * util;
                    const x = i * paso + (paso - ancho) / 2;
                    const y = ARRIBA + util - alto;
                    const ultimo = i === dias.length - 1;
                    const etiqueta = (dias.length - 1 - i) % cada === 0;
                    const valor =
                        dia.registros > 0 &&
                        (ultimo || dia.registros === mayor);

                    return (
                        <g key={dia.fecha}>
                            <rect
                                x={x}
                                y={y}
                                width={ancho}
                                height={Math.max(
                                    alto,
                                    dia.registros > 0 ? 1 : 0,
                                )}
                                rx={2}
                                className={cn(
                                    ultimo ? 'fill-indigo' : 'fill-primario',
                                )}
                            >
                                <title>{`${dia.fecha}: ${num(dia.registros)}`}</title>
                            </rect>
                            {valor && (
                                <text
                                    x={x + ancho / 2}
                                    y={y - 5}
                                    textAnchor="middle"
                                    style={LETRA}
                                    className="fill-texto"
                                >
                                    {num(dia.registros)}
                                </text>
                            )}
                            {etiqueta && (
                                <text
                                    // La de hoy, pegada al borde, se alinea al final para no cortarse.
                                    x={ultimo ? x + ancho : x + ancho / 2}
                                    y={ALTO - 6}
                                    textAnchor={ultimo ? 'end' : 'middle'}
                                    style={LETRA}
                                    className="fill-suave"
                                >
                                    {corta(dia.fecha)}
                                </text>
                            )}
                        </g>
                    );
                })}
                {promedio !== undefined && promedio > 0 && (
                    <line
                        data-testid="linea-promedio"
                        x1={0}
                        x2={ANCHO}
                        y1={ARRIBA + util - (promedio / maximo) * util}
                        y2={ARRIBA + util - (promedio / maximo) * util}
                        strokeDasharray="8 6"
                        strokeWidth={2}
                        className="stroke-alerta"
                    />
                )}
            </svg>
            {/* Los valores de cada barra solo están en su <title>: aquí, el resumen para lectores de pantalla. */}
            <p className="sr-only">
                {`${num(total)} registros en los últimos ${dias.length} días; hoy, ${num(dias.at(-1)?.registros ?? 0)}.${pico ? ` El día con más fue el ${corta(pico.fecha)}, con ${num(pico.registros)}.` : ''}`}
            </p>
        </>
    );
}

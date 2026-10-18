import Barrita from '@/components/barrita';
import { num } from '@/lib/formato';

export type FilaRanking = { nombre: string; valor: number };

type Props = {
    titulo: string;
    filas: FilaRanking[];
    /** Texto cuando no hay filas. */
    vacio?: string;
};

/**
 * Ranking del panel del mapa (RF-MAP-03) con barra proporcional a la primera fila. Junto con
 * las cifras es la alternativa textual del mapa.
 */
export default function RankingMapa({
    titulo,
    filas,
    vacio = 'Aún no hay referidos.',
}: Props) {
    const maximo = Math.max(0, ...filas.map((f) => f.valor));

    return (
        <section aria-label={titulo} className="grid gap-2">
            <h3 className="text-sm font-semibold">{titulo}</h3>
            {filas.length === 0 ? (
                <p className="text-sm text-suave">{vacio}</p>
            ) : (
                <ol className="grid gap-2.5">
                    {filas.map((fila) => (
                        <li key={fila.nombre} className="grid gap-1">
                            <div className="flex justify-between gap-3 text-sm">
                                <span className="truncate">{fila.nombre}</span>
                                <span className="font-semibold tabular-nums">
                                    {num(fila.valor)}
                                </span>
                            </div>
                            <Barrita
                                valor={fila.valor}
                                maximo={maximo}
                                etiqueta={`${fila.nombre}: ${num(fila.valor)} referidos`}
                            />
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}

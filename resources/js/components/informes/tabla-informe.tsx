import { Link } from '@inertiajs/react';
import Barrita from '@/components/barrita';
import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import type { TablaDeInforme } from '@/types/informes';

type Props = {
    tabla: TablaDeInforme;
    /** Supervisores: el aviso de filas de más invita a descargar el Excel. */
    exporta: boolean;
    /** Quien no exporta: dónde ver todas las filas (p. ej. "Sin mesa" en Mis registros, paginado). */
    verTodas?: { texto: string; href: string };
};

const celda = (valor: string | number | null, numero: boolean) =>
    valor === null ? '' : numero ? num(Number(valor)) : String(valor);

/**
 * Informe tabular (RF-INF-03, doc 06 §4): columnas dinámicas, numéricas a la derecha, barra en
 * Personas (o Registros) y fila Total cuando el informe la lleva. En el celular se desplaza en
 * horizontal dentro de su tarjeta.
 */
export default function TablaInforme({ tabla, exporta, verTodas }: Props) {
    const { columnas, filas, totales, barra } = tabla;
    const maximo = barra
        ? Math.max(0, ...filas.map((f) => Number(f[barra] ?? 0)))
        : 0;
    const titulo = `${tabla.titulo} · ${num(tabla.total_filas)} fila(s)`;

    return (
        <section
            aria-label={tabla.titulo}
            className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4"
        >
            <h2 className="font-semibold">{titulo}</h2>

            {filas.length === 0 ? (
                <p className="py-6 text-center text-suave">
                    No hay datos para este informe.
                </p>
            ) : (
                <div
                    className="overflow-x-auto"
                    role="region"
                    aria-label={`Tabla: ${tabla.titulo}`}
                    tabIndex={0}
                >
                    <table className="w-full min-w-max border-collapse text-sm">
                        <thead>
                            <tr className="border-b border-borde text-left text-suave">
                                {columnas.map((c) => (
                                    <th
                                        key={c.clave}
                                        scope="col"
                                        className={cn(
                                            'px-2 py-2 font-semibold',
                                            c.numero && 'text-right',
                                        )}
                                    >
                                        {c.titulo}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {filas.map((fila, i) => (
                                <tr key={i} className="border-b border-borde">
                                    {columnas.map((c) => (
                                        <td
                                            key={c.clave}
                                            className={cn(
                                                'px-2 py-2',
                                                c.numero &&
                                                    'text-right tabular-nums',
                                            )}
                                        >
                                            {c.clave === barra ? (
                                                <div className="flex min-w-32 items-center justify-end gap-2">
                                                    <Barrita
                                                        valor={Number(
                                                            fila[c.clave] ?? 0,
                                                        )}
                                                        maximo={maximo}
                                                        etiqueta={`${c.titulo}: ${celda(fila[c.clave], true)}`}
                                                    />
                                                    <span>
                                                        {celda(
                                                            fila[c.clave],
                                                            true,
                                                        )}
                                                    </span>
                                                </div>
                                            ) : (
                                                celda(fila[c.clave], c.numero)
                                            )}
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                        {totales && (
                            <tfoot>
                                <tr className="font-semibold">
                                    {columnas.map((c, i) => (
                                        <td
                                            key={c.clave}
                                            className={cn(
                                                'px-2 py-2',
                                                c.numero &&
                                                    'text-right tabular-nums',
                                            )}
                                        >
                                            {i === 0
                                                ? 'Total'
                                                : c.numero
                                                  ? celda(
                                                        totales[c.clave] ??
                                                            null,
                                                        true,
                                                    )
                                                  : ''}
                                        </td>
                                    ))}
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            )}

            {tabla.total_filas > filas.length && (
                <p className="text-sm text-suave">
                    {`Se muestran las primeras ${num(filas.length)} de ${num(tabla.total_filas)} filas.${exporta ? ' Descargue el Excel para verlas todas.' : verTodas ? ' ' : ' Use los filtros para verlas por partes.'}`}
                    {!exporta && verTodas && (
                        <Link
                            href={verTodas.href}
                            className="text-primario underline"
                        >
                            {verTodas.texto}
                        </Link>
                    )}
                </p>
            )}
        </section>
    );
}

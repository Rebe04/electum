import Barrita from '@/components/barrita';
import { dec1, num } from '@/lib/formato';
import { colorCandidato } from '@/lib/mapa-resultados';
import type { Conteo, ResultadosConsulta as Datos } from '@/types/consultas';

type Props = { resultados: Datos; candidatos: string[] };

const tarjeta =
    'grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** "n · p %" (RF-CON-08). */
const cifra = (n: number, pct: number) => `${num(n)} · ${dec1(pct)} %`;

function Distribucion({
    titulo,
    filas,
    colores,
}: {
    titulo: string;
    filas: Conteo[];
    colores?: string[];
}) {
    return (
        <section className={tarjeta} aria-label={titulo}>
            <h3 className="font-semibold">{titulo}</h3>
            {filas.length === 0 ? (
                <p className="text-sm text-suave">Sin respuestas.</p>
            ) : (
                <ul className="grid gap-2">
                    {filas.map((f) => (
                        <li key={f.opcion} className="grid gap-1">
                            <div className="flex justify-between gap-2 text-sm">
                                <span>{f.opcion}</span>
                                <span className="tabular-nums">
                                    {cifra(f.n, f.pct)}
                                </span>
                            </div>
                            <Barrita
                                valor={f.pct}
                                maximo={100}
                                etiqueta={`${f.opcion}: ${dec1(f.pct)} %`}
                                color={
                                    colores
                                        ? colorCandidato(colores, f.opcion)
                                        : undefined
                                }
                            />
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Para reforzar (RF-CON-08); también en la pestaña Mapa. */
export function ParaReforzar({ reforzar }: { reforzar: Datos['reforzar'] }) {
    return (
        <section className={tarjeta} aria-labelledby="reforzar">
            <h3 id="reforzar" className="font-semibold">
                Para reforzar
            </h3>
            {reforzar === null ? (
                <p className="text-sm text-suave">
                    Defina el candidato de la campaña en Configuración para ver
                    dónde reforzar.
                </p>
            ) : reforzar.length === 0 ? (
                <p className="text-sm text-suave">
                    Ningún barrio con datos suficientes requiere refuerzo.
                </p>
            ) : (
                <ul className="grid gap-1">
                    {reforzar.map((r) => (
                        <li key={r.barrio} className="text-sm">
                            <strong>{r.barrio}:</strong> {r.detalle}
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Aviso de uso interno de los resultados (RN-19). */
export function AvisoUsoInterno() {
    return (
        <p
            role="note"
            className="rounded-lg border-2 border-dashed border-consulta bg-consulta-fondo p-3 text-sm"
        >
            <strong>USO INTERNO — NO PUBLICAR.</strong> Resultados para uso
            interno de la campaña. No se publican ni se comparten fuera del
            equipo (Ley 2494 de 2025). Cada descarga queda registrada en
            Auditoría.
        </p>
    );
}

/** Pestaña "Resultados" (RF-CON-08): siempre sin las anuladas. */
export default function ResultadosConsulta({
    resultados: r,
    candidatos,
}: Props) {
    return (
        <div className="grid gap-4">
            <AvisoUsoInterno />

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['Consultas válidas', num(r.n)],
                    [
                        'Margen de error (puntos)',
                        r.margen === null ? '—' : `± ${dec1(r.margen)}`,
                    ],
                    ['Nivel de confianza', `${r.confianza} %`],
                    [
                        'Barrios para reforzar',
                        r.reforzar === null ? '—' : num(r.reforzar.length),
                    ],
                ].map(([texto, valor]) => (
                    <div
                        key={texto}
                        className="rounded-tarjeta border border-borde bg-superficie p-3 lg:p-4"
                    >
                        <p className="font-display text-[1.75rem] leading-tight font-semibold tabular-nums">
                            {valor}
                        </p>
                        <p className="text-sm text-suave">{texto}</p>
                    </div>
                ))}
            </div>
            {r.n > 0 && r.n < 100 && (
                <p
                    role="note"
                    className="rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                >
                    Con menos de 100 consultas el margen de error es muy alto.
                    Tome los resultados como una señal, no como una medición.
                </p>
            )}

            <div className="grid gap-4 lg:grid-cols-2">
                <Distribucion
                    titulo="1. Intención de voto"
                    filas={r.intencion}
                    colores={candidatos}
                />
                <Distribucion
                    titulo="2. Segunda opción"
                    filas={r.segunda}
                    colores={candidatos}
                />
                <Distribucion
                    titulo="3. Qué tan decidido está"
                    filas={r.decision}
                />
                <Distribucion
                    titulo="4. Problema principal"
                    filas={r.problema}
                />
            </div>

            <section className={tarjeta} aria-labelledby="edad">
                <h3 id="edad" className="font-semibold">
                    5. Rango de edad
                </h3>
                <ul className="grid gap-2 sm:grid-cols-2">
                    {r.edad.map((e) => (
                        <li
                            key={e.edad}
                            className="grid gap-1 rounded-lg border border-borde p-2 text-sm"
                        >
                            <p className="flex justify-between gap-2 font-semibold">
                                <span>{e.edad}</span>
                                <span className="tabular-nums">
                                    {cifra(e.n, e.pct)}
                                </span>
                            </p>
                            <p className="text-suave">
                                {e.n === 0
                                    ? 'Sin respuestas'
                                    : e.intencion
                                          .map(
                                              (i) =>
                                                  `${i.opcion} ${dec1(i.pct)} %`,
                                          )
                                          .join(' · ')}
                            </p>
                        </li>
                    ))}
                </ul>
            </section>

            <section className={tarjeta} aria-labelledby="blando">
                <h3 id="blando" className="font-semibold">
                    Voto blando
                </h3>
                <p className="text-sm text-suave">
                    De quienes votarían por cada opción, cuántos "pueden
                    cambiar" o "no han decidido".
                </p>
                <ul className="grid gap-2">
                    {r.blando.map((b) => (
                        <li key={b.opcion} className="grid gap-1">
                            <div className="flex justify-between gap-2 text-sm">
                                <span>{b.opcion}</span>
                                <span className="tabular-nums">
                                    {num(b.blandos)} de {num(b.votantes)} ·{' '}
                                    {dec1(b.pct)} %
                                </span>
                            </div>
                            <Barrita
                                valor={b.pct}
                                maximo={100}
                                etiqueta={`${b.opcion}: ${dec1(b.pct)} %`}
                            />
                        </li>
                    ))}
                </ul>
            </section>

            <Distribucion
                titulo={
                    r.segunda_blandos.rivales
                        ? 'Segunda opción del voto blando de los rivales'
                        : 'Segunda opción del voto blando'
                }
                filas={r.segunda_blandos.opciones}
                colores={candidatos}
            />

            <section className={tarjeta} aria-labelledby="por-barrio">
                <h3 id="por-barrio" className="font-semibold">
                    Por barrio
                </h3>
                <p className="text-sm text-suave">
                    Quién va adelante solo se muestra en barrios con 30
                    consultas o más.
                </p>
                {r.barrios.length === 0 ? (
                    <p className="text-sm text-suave">Sin respuestas.</p>
                ) : (
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {r.barrios.map((b) => (
                            <li
                                key={b.barrio_id}
                                className="grid gap-0.5 rounded-lg border border-borde p-2 text-sm"
                            >
                                <p className="font-semibold">{b.barrio}</p>
                                <p className="tabular-nums">
                                    {num(b.n)} consultas · margen ±{' '}
                                    {dec1(b.margen ?? 0)}
                                </p>
                                <p>
                                    {b.suficiente
                                        ? `Va adelante: ${b.lider} · ${dec1(b.ventaja)} pts`
                                        : 'Pocas consultas'}
                                </p>
                                <p className="text-suave">
                                    Voto blando {dec1(b.blando_pct)} %
                                    {b.propio_pct !== null &&
                                        ` · Campaña ${dec1(b.propio_pct)} %`}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <ParaReforzar reforzar={r.reforzar} />
        </div>
    );
}

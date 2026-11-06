import { router } from '@inertiajs/react';
import Barrita from '@/components/barrita';
import Campo from '@/components/campo';
import { NativeSelect } from '@/components/ui/native-select';
import { dec1, num } from '@/lib/formato';
import { colorCandidato } from '@/lib/mapa-resultados';
import { show } from '@/routes/consultas';
import type {
    Conteo,
    FiltrosConsulta,
    ResultadosConsulta as Datos,
} from '@/types/consultas';

type Props = {
    consultaId: number;
    resultados: Datos;
    filtros: FiltrosConsulta;
    /** Las opciones de la pregunta principal, para su color fijo. */
    candidatos: string[];
};

const tarjeta =
    'grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** "n · p %" (RF-CON-08). */
const cifra = (n: number, pct: number) => `${num(n)} · ${dec1(pct)} %`;

function Filas({ filas, colores }: { filas: Conteo[]; colores?: string[] }) {
    return (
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
                    Defina la opción de la campaña en Configuración para ver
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

/** Cruce (RF-CON-08): otra pregunta repartida dentro de cada opción de la principal. */
function Cruce({ consultaId, resultados: r, filtros }: Props) {
    if (r.preguntas_cruce.length === 0) {
        return null;
    }

    function elegir(pregunta: string) {
        router.get(
            show.url(consultaId, {
                query: {
                    pestana: 'resultados',
                    ...(filtros.barrio && { barrio: filtros.barrio }),
                    ...(filtros.desde && { desde: filtros.desde }),
                    ...(filtros.hasta && { hasta: filtros.hasta }),
                    cruce: pregunta,
                },
            }),
            {},
            { preserveScroll: true, preserveState: true },
        );
    }

    return (
        <section className={tarjeta} aria-labelledby="cruce">
            <h3 id="cruce" className="font-semibold">
                Cruce con la pregunta principal
            </h3>
            {r.cruce === null ? (
                <p className="text-sm text-suave">
                    Marque una pregunta principal en Configuración para ver el
                    cruce.
                </p>
            ) : (
                <>
                    <p className="text-sm text-suave">
                        De quienes eligieron cada opción de "
                        {r.pregunta_principal}", cómo respondieron la otra
                        pregunta.
                    </p>
                    <Campo id="pregunta-cruce" etiqueta="Pregunta a cruzar">
                        {(control) => (
                            <NativeSelect
                                {...control}
                                value={r.cruce?.pregunta_id ?? ''}
                                onChange={(e) => elegir(e.target.value)}
                            >
                                {r.preguntas_cruce.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.texto}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    {r.cruce.filas.length === 0 ? (
                        <p className="text-sm text-suave">Sin respuestas.</p>
                    ) : (
                        <ul className="grid gap-3 lg:grid-cols-2">
                            {r.cruce.filas.map((f) => (
                                <li
                                    key={f.opcion}
                                    className="grid gap-2 rounded-lg border border-borde p-3"
                                >
                                    <p className="flex justify-between gap-2 font-semibold">
                                        <span>{f.opcion}</span>
                                        <span className="tabular-nums">
                                            {num(f.n)}
                                        </span>
                                    </p>
                                    <Filas filas={f.reparto} />
                                </li>
                            ))}
                        </ul>
                    )}
                </>
            )}
        </section>
    );
}

/** Pestaña "Resultados" (RF-CON-08): siempre sin las anuladas. */
export default function ResultadosConsulta(props: Props) {
    const { resultados: r, candidatos } = props;
    const conPrincipal = r.pregunta_principal !== null;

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
                {r.preguntas.map((p, i) => (
                    <section
                        key={p.id}
                        className={tarjeta}
                        aria-label={p.texto}
                    >
                        <h3 className="flex flex-wrap items-center gap-2 font-semibold">
                            {i + 1}. {p.texto}
                            {p.principal && (
                                <span className="rounded-full bg-consulta-fondo px-2 py-0.5 text-xs">
                                    Principal
                                </span>
                            )}
                        </h3>
                        <Filas
                            filas={p.opciones}
                            colores={p.principal ? candidatos : undefined}
                        />
                    </section>
                ))}
            </div>

            <Cruce {...props} />

            <section className={tarjeta} aria-labelledby="por-barrio">
                <h3 id="por-barrio" className="font-semibold">
                    Por barrio
                </h3>
                {conPrincipal && (
                    <p className="text-sm text-suave">
                        Quién va adelante solo se muestra en barrios con 30
                        consultas o más.
                    </p>
                )}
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
                                {conPrincipal && (
                                    <p>
                                        {b.suficiente
                                            ? `Va adelante: ${b.lider} · ${dec1(b.ventaja)} pts`
                                            : 'Pocas consultas'}
                                    </p>
                                )}
                                {b.propio_pct !== null && (
                                    <p className="text-suave">
                                        Campaña {dec1(b.propio_pct)} %
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <ParaReforzar reforzar={r.reforzar} />
        </div>
    );
}

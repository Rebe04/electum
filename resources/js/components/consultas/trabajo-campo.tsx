import { router } from '@inertiajs/react';
import { useState } from 'react';
import Kpi from '@/components/kpi';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { mostrarAviso } from '@/lib/avisos';
import { dec1, num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { anular, restaurar } from '@/routes/consultas';
import { aceptar, descartar } from '@/routes/consultas/revisiones';
import type { CampoConsulta } from '@/types/consultas';

type Props = { consultaId: number; campo: CampoConsulta };

const tarjeta =
    'grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** Barra del avance frente a la meta: verde ≥ 100 %, ámbar ≥ 60 %, roja por debajo (RF-CON-06). */
function colorAvance(pct: number): string {
    if (pct >= 100) {
        return 'bg-ok';
    }

    return pct >= 60 ? 'bg-alerta' : 'bg-peligro';
}

/**
 * Pestaña "Trabajo de campo" (RF-CON-06, RF-CON-07, RF-CON-13): KPIs, avance por barrio y por
 * encuestador, respuestas por revisar, alertas de calidad con anulación y respuestas anuladas con
 * "Restaurar". No usa los filtros de Resultados ni muestra respuestas sueltas (RN-19).
 */
export default function TrabajoCampo({ consultaId, campo }: Props) {
    const [anulando, setAnulando] = useState<number[] | null>(null);
    const [descartando, setDescartando] = useState<number | null>(null);
    const { kpis } = campo;

    function restaurarRespuesta(id: number) {
        router.delete(restaurar.url([consultaId, id]), {
            preserveScroll: true,
            onError: (errores) => {
                const [mensaje] = Object.values(errores);
                if (mensaje) {
                    mostrarAviso({ tipo: 'error', mensaje });
                }
            },
        });
    }

    function aceptarRevision(id: number) {
        router.post(
            aceptar.url([consultaId, id]),
            {},
            {
                preserveScroll: true,
                onError: (errores) => {
                    const [mensaje] = Object.values(errores);
                    if (mensaje) {
                        mostrarAviso({ tipo: 'error', mensaje });
                    }
                },
            },
        );
    }

    return (
        <div className="grid gap-4">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Kpi valor={kpis.recibidas} texto="Consultas recibidas" />
                <Kpi valor={kpis.meta} texto="Meta total" />
                <div className="rounded-tarjeta border border-borde bg-superficie p-3 lg:p-4">
                    <p className="font-display text-[1.75rem] leading-tight font-semibold tabular-nums lg:text-[2rem]">
                        {kpis.avance === null ? '—' : `${num(kpis.avance)} %`}
                    </p>
                    <p className="text-sm text-suave">Avance</p>
                </div>
                <Kpi
                    valor={kpis.encuestadores_con_alertas}
                    texto="Encuestadores con alertas"
                    alerta={kpis.encuestadores_con_alertas > 0}
                />
            </div>
            {kpis.anuladas > 0 && (
                <p className="text-sm text-suave">
                    {num(kpis.anuladas)} respuesta(s) anulada(s) no cuentan.
                </p>
            )}

            <section className={tarjeta} aria-labelledby="avance-barrios">
                <h2 id="avance-barrios" className="font-semibold">
                    Avance por barrio frente a la meta
                </h2>
                {campo.barrios.length === 0 ? (
                    <p className="text-suave">
                        Asigne barrios en "Barrios y metas".
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {campo.barrios.map((b) => (
                            <li key={b.barrio_id} className="grid gap-1">
                                <div className="flex flex-wrap justify-between gap-2 text-sm">
                                    <span className="font-semibold">
                                        {b.nombre}
                                    </span>
                                    <span className="tabular-nums">
                                        {num(b.hechas)} de {num(b.meta)} ·{' '}
                                        {dec1(b.pct)} %
                                    </span>
                                </div>
                                <div className="h-2 overflow-hidden rounded-full bg-neutro-fondo">
                                    <div
                                        className={cn(
                                            'h-full rounded-full',
                                            colorAvance(b.pct),
                                        )}
                                        style={{
                                            width: `${Math.min(100, b.pct)}%`,
                                        }}
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {campo.encuestadores.length > 0 && (
                <section className={tarjeta} aria-labelledby="encuestadores">
                    <h2 id="encuestadores" className="font-semibold">
                        Encuestadores
                    </h2>
                    <ul className="grid gap-2 sm:grid-cols-2">
                        {campo.encuestadores.map((e) => (
                            <li
                                key={e.id}
                                className="grid gap-1 rounded-lg border border-borde p-3 text-sm"
                            >
                                <p className="font-semibold">{e.encuestador}</p>
                                <p className="text-suave">{e.barrios}</p>
                                <p className="tabular-nums">
                                    Hoy {num(e.hoy)} · Total {num(e.total)} ·
                                    Meta {num(e.meta)}
                                </p>
                                <p
                                    className={
                                        e.alertas.length > 0
                                            ? 'font-semibold text-alerta'
                                            : 'text-ok'
                                    }
                                >
                                    {e.alertas.length > 0
                                        ? `⚠ ${e.alertas.join('; ')}`
                                        : 'Normal'}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {campo.por_revisar.length > 0 && (
                <section className={tarjeta} aria-labelledby="por-revisar">
                    <h2 id="por-revisar" className="font-semibold">
                        Respuestas por revisar ({num(kpis.por_revisar)})
                    </h2>
                    <p className="text-sm text-suave">
                        Llegaron de celulares que las tenían guardadas sin
                        señal, o no se pudieron contar. No se incluyen en los
                        resultados hasta que las acepte. Las respuestas se ven
                        en la hoja "Por revisar" del Excel.
                    </p>
                    <ul className="grid gap-2">
                        {campo.por_revisar.map((r) => (
                            <li
                                key={r.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-borde p-2 text-sm"
                            >
                                <div className="grid gap-0.5">
                                    <p className="tabular-nums">
                                        {r.hora} · {r.barrio} · {r.encuestador}
                                    </p>
                                    <p className="text-alerta">{r.motivo}</p>
                                </div>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => aceptarRevision(r.id)}
                                    >
                                        Aceptar
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setDescartando(r.id)}
                                    >
                                        Descartar
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section className={tarjeta} aria-labelledby="alertas">
                <h2 id="alertas" className="font-semibold">
                    Alertas de calidad para revisar
                </h2>
                <p className="text-sm text-suave">
                    Se marcan 6 o más consultas en 10 minutos, o 4 o más
                    respuestas idénticas seguidas del mismo encuestador. Revise
                    y anule si no son reales.
                </p>
                {campo.alertas.length === 0 ? (
                    <p className="text-ok">Sin alertas. ✓</p>
                ) : (
                    campo.alertas.map((g) => (
                        <div key={g.encuestador_id} className="grid gap-2">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="font-semibold">
                                    {g.encuestador}
                                </h3>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setAnulando(
                                            g.respuestas.map((r) => r.id),
                                        )
                                    }
                                >
                                    Anular las marcadas
                                </Button>
                            </div>
                            {g.total > g.respuestas.length && (
                                <p className="text-sm text-suave">
                                    Se muestran las primeras{' '}
                                    {num(g.respuestas.length)} de {num(g.total)}
                                    . Al anularlas aparecen las siguientes.
                                </p>
                            )}
                            <ul className="grid gap-2">
                                {g.respuestas.map((r) => (
                                    <li
                                        key={r.id}
                                        className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-borde p-2 text-sm"
                                    >
                                        <div className="grid gap-0.5">
                                            <p className="tabular-nums">
                                                {r.hora} · {r.barrio}
                                            </p>
                                            <p className="text-alerta">
                                                {r.motivos.join('; ')}
                                            </p>
                                        </div>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setAnulando([r.id])}
                                        >
                                            Anular
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))
                )}
            </section>

            {campo.anuladas.length > 0 && (
                <section className={tarjeta} aria-labelledby="anuladas">
                    <h2 id="anuladas" className="font-semibold">
                        Respuestas anuladas
                    </h2>
                    {kpis.anuladas > campo.anuladas.length && (
                        <p className="text-sm text-suave">
                            Se muestran las {num(campo.anuladas.length)} más
                            recientes de {num(kpis.anuladas)}.
                        </p>
                    )}
                    <ul className="grid gap-2">
                        {campo.anuladas.map((r) => (
                            <li
                                key={r.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-borde p-2 text-sm"
                            >
                                <div className="grid gap-0.5">
                                    <p className="tabular-nums">
                                        {r.hora} · {r.barrio} · {r.encuestador}
                                    </p>
                                    <p className="text-suave">
                                        Motivo: {r.motivo}
                                    </p>
                                </div>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => restaurarRespuesta(r.id)}
                                >
                                    Restaurar
                                </Button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {descartando !== null && (
                <DescartarRevision
                    consultaId={consultaId}
                    id={descartando}
                    onCerrar={() => setDescartando(null)}
                />
            )}

            {anulando !== null && (
                <AnularRespuestas
                    consultaId={consultaId}
                    ids={anulando}
                    onCerrar={() => setAnulando(null)}
                />
            )}
        </div>
    );
}

type PropsDescartar = { consultaId: number; id: number; onCerrar: () => void };

/** Modal de descarte (RF-CON-13): motivo obligatorio de hasta 200 caracteres; no se borra. */
function DescartarRevision({ consultaId, id, onCerrar }: PropsDescartar) {
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);

    function confirmar() {
        router.delete(descartar.url([consultaId, id]), {
            data: { motivo },
            preserveScroll: true,
            onStart: () => setEnviando(true),
            onSuccess: onCerrar,
            onError: (errores) => setError(Object.values(errores)[0] ?? null),
            onFinish: () => setEnviando(false),
        });
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Descartar respuesta"
            descripcion="La respuesta no se borra: queda como descartada y sigue en el Excel."
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        variant="destructive"
                        disabled={enviando || motivo.trim() === ''}
                        onClick={confirmar}
                    >
                        {enviando && <Spinner />}
                        Descartar
                    </Button>
                </>
            }
        >
            <div className="grid gap-1.5">
                <Label htmlFor="motivo-descarte">Motivo</Label>
                <Textarea
                    id="motivo-descarte"
                    value={motivo}
                    maxLength={200}
                    rows={3}
                    aria-invalid={error ? true : undefined}
                    onChange={(e) => setMotivo(e.target.value)}
                />
                {error && (
                    <p role="alert" className="text-sm text-peligro">
                        {error}
                    </p>
                )}
            </div>
        </Modal>
    );
}

type PropsAnular = { consultaId: number; ids: number[]; onCerrar: () => void };

/** Modal de anulación (RF-CON-07): motivo obligatorio de hasta 200 caracteres. */
function AnularRespuestas({ consultaId, ids, onCerrar }: PropsAnular) {
    const [motivo, setMotivo] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [enviando, setEnviando] = useState(false);

    function confirmar() {
        router.post(
            anular.url(consultaId),
            { respuestas: ids, motivo },
            {
                preserveScroll: true,
                onStart: () => setEnviando(true),
                onSuccess: onCerrar,
                onError: (errores) =>
                    setError(Object.values(errores)[0] ?? null),
                onFinish: () => setEnviando(false),
            },
        );
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={
                ids.length === 1
                    ? 'Anular respuesta'
                    : `Anular ${ids.length} respuestas`
            }
            descripcion="Las respuestas anuladas no cuentan en los resultados. Se pueden restaurar."
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        variant="destructive"
                        disabled={enviando || motivo.trim() === ''}
                        onClick={confirmar}
                    >
                        {enviando && <Spinner />}
                        Anular
                    </Button>
                </>
            }
        >
            <div className="grid gap-1.5">
                <Label htmlFor="motivo-anulacion">Motivo</Label>
                <Textarea
                    id="motivo-anulacion"
                    value={motivo}
                    maxLength={200}
                    rows={3}
                    placeholder="Ej.: consultas inventadas, se repiten las respuestas"
                    aria-invalid={error ? true : undefined}
                    onChange={(e) => setMotivo(e.target.value)}
                />
                {error && (
                    <p role="alert" className="text-sm text-peligro">
                        {error}
                    </p>
                )}
            </div>
        </Modal>
    );
}

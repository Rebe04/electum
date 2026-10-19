import { Head, Link, router, usePoll } from '@inertiajs/react';
import { Download, RefreshCw } from 'lucide-react';
import Barrita from '@/components/barrita';
import Chip from '@/components/chip';
import Kpi from '@/components/kpi';
import Modal from '@/components/modal';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { horaCorta, num } from '@/lib/formato';
import { exportar, index } from '@/routes/diae';
import { index as listas } from '@/routes/listas';
import { COLORES_CANDIDATOS } from '@/types/dia-e';
import type {
    DetalleReporte,
    ReporteTablero,
    TableroDiaE,
} from '@/types/dia-e';

type Props = {
    admin: boolean;
    tablero: TableroDiaE;
    reporte: DetalleReporte | null;
};

/** Cada cuánto se refresca el tablero mientras está abierto (RF-DIA-07). */
const REFRESCO_MS = 30_000;

const tarjeta = 'grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta';
const celda = 'border-b border-borde px-2 py-2 text-left align-top';

function porcentaje(valor: number): string {
    return valor.toLocaleString('es-CO', { maximumFractionDigits: 1 });
}

function verReporte(id: number) {
    router.reload({ only: ['reporte'], data: { reporte: id } });
}

function cerrarReporte() {
    router.get(
        index.url(),
        {},
        {
            only: ['reporte'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

/**
 * Tablero del Día E (RF-DIA-07, RF-DIA-08): mesas reportadas, conteo consolidado, avance por puesto
 * y reportes recibidos; se refresca solo cada 30 s mientras está abierto.
 */
export default function DiaEIndex({ admin, tablero, reporte }: Props) {
    usePoll(REFRESCO_MS, { only: ['tablero'] });

    const maximo = Math.max(0, ...tablero.consolidado.map((c) => c.votos));
    const conMesas = tablero.mesas_total > 0;

    return (
        <>
            <Head title="Día E" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-display text-xl font-semibold">
                            Día de la elección
                        </h1>
                        <p className="text-sm text-suave">
                            Reportes del E-14 enviados por los testigos desde
                            las mesas. Se actualiza solo cada 30 segundos.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            onClick={() => router.reload({ only: ['tablero'] })}
                        >
                            <RefreshCw aria-hidden="true" />
                            Actualizar
                        </Button>
                        <Button asChild>
                            <a href={exportar.url()}>
                                <Download aria-hidden="true" />
                                Excel
                            </a>
                        </Button>
                    </div>
                </div>

                {tablero.candidatos === 0 && (
                    <Alert>
                        <AlertDescription>
                            {admin ? (
                                <>
                                    Cargue los candidatos del E-14 en{' '}
                                    <Link
                                        href={listas.url()}
                                        className="underline"
                                    >
                                        Listas
                                    </Link>{' '}
                                    para que los testigos puedan reportar.
                                </>
                            ) : (
                                'El administrador aún no ha cargado los candidatos del E-14.'
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Kpi
                        valor={tablero.mesas_reportadas}
                        de={conMesas ? tablero.mesas_total : undefined}
                        texto={
                            tablero.porcentaje_mesas === null
                                ? 'Mesas reportadas'
                                : `Mesas reportadas (${tablero.porcentaje_mesas} %)`
                        }
                    />
                    <Kpi valor={tablero.votos_urna} texto="Votos en la urna" />
                    <Kpi valor={tablero.blanco} texto="Votos en blanco" />
                    <Kpi
                        valor={tablero.alertas}
                        texto="Reportes con alerta"
                        alerta={tablero.alertas > 0}
                    />
                </div>

                <section aria-labelledby="consolidado" className={tarjeta}>
                    <div>
                        <h2
                            id="consolidado"
                            className="font-display text-lg font-semibold"
                        >
                            Conteo consolidado
                        </h2>
                        <p className="text-sm text-suave">
                            Suma de los E-14 reportados. Es un conteo de la
                            campaña, no un resultado oficial.
                        </p>
                    </div>
                    {tablero.mesas_reportadas === 0 ? (
                        <p className="text-suave">Aún no hay reportes.</p>
                    ) : (
                        <>
                            <ul className="grid gap-3">
                                {tablero.consolidado.map((c) => (
                                    <li
                                        key={c.candidato_id}
                                        className="grid gap-1"
                                    >
                                        <div className="flex justify-between gap-2">
                                            <span className="font-semibold">
                                                {c.nombre}
                                            </span>
                                            <span className="tabular-nums">
                                                {num(c.votos)} ·{' '}
                                                {porcentaje(c.porcentaje)} %
                                            </span>
                                        </div>
                                        <Barrita
                                            valor={c.votos}
                                            maximo={maximo}
                                            etiqueta={`${c.nombre}: ${num(c.votos)} votos`}
                                            color={
                                                COLORES_CANDIDATOS[
                                                    c.posicion %
                                                        COLORES_CANDIDATOS.length
                                                ]
                                            }
                                        />
                                    </li>
                                ))}
                            </ul>
                            <p className="text-sm text-suave tabular-nums">
                                Nulos: {num(tablero.nulos)} · No marcados:{' '}
                                {num(tablero.no_marcados)}
                            </p>
                        </>
                    )}
                </section>

                <section aria-labelledby="avance" className={tarjeta}>
                    <h2
                        id="avance"
                        className="font-display text-lg font-semibold"
                    >
                        Avance por puesto
                    </h2>
                    <div
                        className="overflow-x-auto"
                        role="region"
                        aria-labelledby="avance"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[560px] text-sm">
                            <thead>
                                <tr>
                                    <th className={celda}>Municipio</th>
                                    <th className={celda}>Puesto</th>
                                    <th className={`${celda} text-right`}>
                                        Mesas
                                    </th>
                                    <th className={`${celda} text-right`}>
                                        Reportadas
                                    </th>
                                    <th className={celda}>Mesas pendientes</th>
                                </tr>
                            </thead>
                            <tbody>
                                {tablero.avance.map((p) => (
                                    <tr key={p.puesto_id}>
                                        <td className={celda}>{p.municipio}</td>
                                        <td className={celda}>{p.puesto}</td>
                                        <td
                                            className={`${celda} text-right tabular-nums`}
                                        >
                                            {p.mesas ?? ''}
                                        </td>
                                        <td
                                            className={`${celda} text-right tabular-nums`}
                                        >
                                            {num(p.reportadas)}
                                        </td>
                                        <td className={celda}>
                                            {p.pendientes === null
                                                ? 'Defina las mesas del puesto'
                                                : p.pendientes.length === 0
                                                  ? '—'
                                                  : p.pendientes.join(', ')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="reportes" className="grid gap-3">
                    <h2
                        id="reportes"
                        className="font-display text-lg font-semibold"
                    >
                        Reportes recibidos ({num(tablero.total_reportes)})
                    </h2>
                    {tablero.reportes.length === 0 ? (
                        <p className="text-suave">
                            Todavía no han llegado reportes.
                        </p>
                    ) : (
                        <ul className="grid gap-3">
                            {tablero.reportes.map((r) => (
                                <TarjetaReporte key={r.id} reporte={r} />
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <Modal
                abierto={reporte !== null}
                onCerrar={cerrarReporte}
                titulo={
                    reporte ? `${reporte.puesto} · Mesa ${reporte.mesa}` : ''
                }
            >
                {reporte && <VerReporte reporte={reporte} />}
            </Modal>
        </>
    );
}

function TarjetaReporte({ reporte }: { reporte: ReporteTablero }) {
    return (
        <li className="grid gap-2 rounded-tarjeta bg-superficie p-4 shadow-tarjeta">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-semibold">
                    {reporte.puesto} · Mesa {reporte.mesa}
                </span>
                {reporte.alertas.length === 0 ? (
                    <Chip variante="ok">Cuadra</Chip>
                ) : (
                    <Chip variante="mal">Revisar</Chip>
                )}
                {!reporte.principal && (
                    <Chip
                        variante="sinmesa"
                        titulo="Hay un reporte más reciente de esta mesa: este no cuenta en el consolidado."
                    >
                        Reemplazado
                    </Chip>
                )}
            </div>
            <p className="text-sm text-suave">
                {reporte.testigo} · Hora {horaCorta(reporte.hora)} · Urna{' '}
                {num(reporte.votos_urna)}
            </p>
            {reporte.alertas.length > 0 && (
                <ul className="grid gap-1 text-sm text-peligro">
                    {reporte.alertas.map((alerta) => (
                        <li key={alerta}>{alerta}</li>
                    ))}
                </ul>
            )}
            <Button
                variant="outline"
                className="min-h-11 justify-self-start"
                onClick={() => verReporte(reporte.id)}
            >
                Ver E-14
            </Button>
        </li>
    );
}

function VerReporte({ reporte }: { reporte: DetalleReporte }) {
    const filas: [string, number | null][] = [
        ['Sufragantes (E-11)', reporte.sufragantes],
        ['Votos en la urna', reporte.votos_urna],
        ...reporte.votos.map((v): [string, number] => [v.nombre, v.votos]),
        ['En blanco', reporte.blanco],
        ['Nulos', reporte.nulos],
        ['No marcados', reporte.no_marcados],
    ];

    return (
        <div className="grid gap-3 overflow-y-auto px-4 pb-4 sm:px-0 sm:pb-0">
            <div className="text-sm text-suave">
                <p>{reporte.municipio}</p>
                <p>
                    Testigo: {reporte.testigo}
                    {reporte.telefono && ` · Tel. ${reporte.telefono}`}
                </p>
                <p>Hora {horaCorta(reporte.hora)}</p>
            </div>
            {reporte.alertas.length > 0 && (
                <ul className="grid gap-1 text-sm text-peligro">
                    {reporte.alertas.map((alerta) => (
                        <li key={alerta}>{alerta}</li>
                    ))}
                </ul>
            )}
            <a
                href={reporte.foto}
                target="_blank"
                rel="noopener noreferrer"
                className="grid gap-1"
            >
                <img
                    src={reporte.foto}
                    alt={`Foto del E-14 de la mesa ${reporte.mesa}`}
                    className="max-h-[50vh] w-full rounded-control border border-borde object-contain"
                />
                <span className="text-sm text-suave">
                    Toque la foto para verla en tamaño completo.
                </span>
            </a>
            <table className="w-full text-sm">
                <tbody>
                    {filas.map(([etiqueta, valor]) => (
                        <tr key={etiqueta}>
                            <th className={`${celda} font-normal`}>
                                {etiqueta}
                            </th>
                            <td className={`${celda} text-right tabular-nums`}>
                                {valor === null ? '—' : num(valor)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {reporte.observaciones && (
                <p className="text-sm">
                    <span className="font-semibold">Observaciones: </span>
                    {reporte.observaciones}
                </p>
            )}
        </div>
    );
}

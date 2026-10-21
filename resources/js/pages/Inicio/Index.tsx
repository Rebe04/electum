import { Deferred, Head, Link, router } from '@inertiajs/react';
import { RefreshCw, UserPlus } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import Barrita from '@/components/barrita';
import BotonDescarga from '@/components/boton-descarga';
import Chip from '@/components/chip';
import GraficaDias from '@/components/informes/grafica-dias';
import Kpi from '@/components/kpi';
import MapaInicio from '@/components/mapa/mapa-inicio';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { haceCuanto, horaCorta, num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { exportar } from '@/routes';
import { index as duplicados } from '@/routes/duplicados';
import { index as informes } from '@/routes/informes';
import { index as verMapa } from '@/routes/mapa';
import { create as registrar } from '@/routes/referidos';
import { index as testigos } from '@/routes/testigos';
import type {
    BarrioInicio,
    LiderInicio,
    Primeras,
    PropsInicio,
} from '@/types/inicio';

const tarjeta = 'rounded-tarjeta bg-superficie p-4 shadow-tarjeta';
const enlace =
    'text-sm font-medium text-primario underline-offset-4 hover:underline';

const PERIODOS = [7, 14, 30] as const;
type Periodo = (typeof PERIODOS)[number];

/** Mientras llega una prop diferida: un bloque gris del mismo alto. */
function Cargando({ alto }: { alto: string }) {
    return (
        <div
            role="status"
            aria-label="Cargando"
            className={cn('animate-pulse rounded-lg bg-neutro-fondo', alto)}
        />
    );
}

// RF-INF-06 (MEJORA-07) · doc 06 §5.6-bis. Las cifras salen de los mismos cálculos de Informes.
export default function InicioIndex({
    supervisor,
    admin,
    lectura = false,
    hoy,
    actualizado,
    resumen,
    cruces,
    mesas,
    barrios,
    lideres,
    mapa,
}: PropsInicio) {
    const titulo = admin
        ? 'Resumen de la campaña'
        : supervisor
          ? 'Resumen de mi equipo'
          : 'Mis referidos';

    return (
        <>
            <Head title="Inicio" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-semibold">{titulo}</h1>
                        <p className="flex items-center gap-1 text-sm text-suave">
                            {`Actualizado a las ${horaCorta(actualizado)}`}
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => router.reload()}
                            >
                                <RefreshCw aria-hidden="true" />
                                Actualizar
                            </Button>
                        </p>
                    </div>
                    {supervisor ? (
                        <BotonDescarga
                            href={exportar.url('completo')}
                            variant="default"
                        >
                            Exportar a Excel
                        </BotonDescarga>
                    ) : (
                        <Button asChild>
                            <Link href={registrar.url()}>
                                <UserPlus aria-hidden="true" />
                                Registrar persona
                            </Link>
                        </Button>
                    )}
                </div>

                {supervisor ? (
                    <CifrasEquipo
                        lectura={lectura}
                        resumen={resumen}
                        cruces={cruces ?? 0}
                        mesas={mesas ?? { con_testigo: 0, definidas: 0 }}
                    />
                ) : (
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                        <Kpi valor={resumen.personas} texto="Personas únicas" />
                        <Kpi valor={resumen.hoy} texto="Registrados hoy" />
                        <Kpi
                            valor={resumen.ultimos_7_dias}
                            texto="Últimos 7 días"
                        />
                        <Kpi
                            valor={resumen.personas_duplicadas}
                            texto="Personas duplicadas"
                            alerta={resumen.personas_duplicadas > 0}
                        />
                        <Kpi valor={resumen.sin_mesa} texto="Sin mesa" />
                    </div>
                )}

                <div className="grid gap-4 lg:grid-cols-[3fr_2fr]">
                    <RegistrosPorDia dias={resumen.por_dia} />
                    <section
                        aria-labelledby="titulo-barrios"
                        className={cn(tarjeta, 'grid content-start gap-3')}
                    >
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 id="titulo-barrios" className="font-semibold">
                                Personas por barrio o vereda
                            </h2>
                            <div className="flex items-baseline gap-3">
                                {supervisor && (
                                    <Link
                                        href={verMapa.url()}
                                        className={enlace}
                                    >
                                        Ver mapa
                                    </Link>
                                )}
                                <Link
                                    href={informes.url({
                                        query: { tipo: 'barrios' },
                                    })}
                                    className={enlace}
                                >
                                    Ver informe
                                </Link>
                            </div>
                        </div>
                        {/* RF-INF-06: el mapa del municipio solo a los supervisores; la lista sigue debajo. */}
                        {supervisor && (
                            <Deferred
                                data="mapa"
                                fallback={<Cargando alto="h-64" />}
                            >
                                {mapa ? <MapaInicio mapa={mapa} /> : null}
                            </Deferred>
                        )}
                        <Deferred
                            data="barrios"
                            fallback={<Cargando alto="h-48" />}
                        >
                            <Barrios barrios={barrios} />
                        </Deferred>
                    </section>
                </div>

                {supervisor && (
                    <section
                        aria-labelledby="titulo-lideres"
                        className={cn(tarjeta, 'grid gap-3')}
                    >
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 id="titulo-lideres" className="font-semibold">
                                Líderes con más referidos
                            </h2>
                            <div className="flex items-baseline gap-3">
                                {lideres && (
                                    <span className="text-sm text-suave">
                                        {`${num(lideres.filas.length)} de ${num(lideres.total)}`}
                                    </span>
                                )}
                                <Link
                                    href={informes.url({
                                        query: { tipo: 'lideres' },
                                    })}
                                    className={enlace}
                                >
                                    Ver todos
                                </Link>
                            </div>
                        </div>
                        <Deferred
                            data="lideres"
                            fallback={<Cargando alto="h-56" />}
                        >
                            <Lideres
                                lideres={lideres}
                                admin={admin}
                                hoy={hoy}
                            />
                        </Deferred>
                    </section>
                )}
            </div>
        </>
    );
}

type Cifra = {
    titulo: string;
    valor: string;
    destacada?: boolean;
    alerta?: boolean;
    children?: ReactNode;
};

/** Una cifra del tablero de supervisores; la destacada va en azul noche. */
function Cifra({
    titulo,
    valor,
    destacada = false,
    alerta = false,
    children,
}: Cifra) {
    return (
        <div
            className={cn(
                'grid content-start gap-1 rounded-tarjeta p-3 lg:p-4',
                destacada
                    ? 'bg-noche text-white'
                    : 'border border-borde bg-superficie',
            )}
        >
            <p
                className={cn(
                    'text-sm',
                    destacada ? 'text-sobre-noche' : 'text-suave',
                )}
            >
                {titulo}
            </p>
            <p
                className={cn(
                    // A 360 px la tarjeta es angosta: "1.250 / 2.000" cabe en una línea con la letra menor.
                    'font-display text-2xl leading-tight font-semibold tabular-nums sm:text-[1.75rem] lg:text-[2rem]',
                    destacada
                        ? 'text-cian'
                        : alerta
                          ? 'text-alerta'
                          : 'text-texto',
                )}
            >
                {valor}
            </p>
            {children}
        </div>
    );
}

function CifrasEquipo({
    lectura,
    resumen,
    cruces,
    mesas,
}: {
    lectura: boolean;
    resumen: PropsInicio['resumen'];
    cruces: number;
    mesas: { con_testigo: number; definidas: number };
}) {
    const equipo = resumen.equipo ?? {
        total: 0,
        con_registros: 0,
        activos_24h: 0,
    };
    // El candidato no entra a Duplicados ni a Testigos (RN-23): ve las cifras sin los enlaces.

    return (
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Cifra
                titulo="Referidos activos"
                valor={num(resumen.registros)}
                destacada
            >
                <p className="text-sm text-sobre-noche">
                    {`+${num(resumen.ultimos_7_dias)} en los últimos 7 días`}
                </p>
                <p className="text-sm text-sobre-noche">
                    {`${num(resumen.personas)} personas únicas`}
                </p>
            </Cifra>
            <Cifra titulo="Líderes activos" valor={num(equipo.total)}>
                <p className="text-sm text-suave">
                    {`${num(equipo.activos_24h)} ingresaron en las últimas 24 h`}
                </p>
            </Cifra>
            <Cifra
                titulo="Duplicados por resolver"
                valor={num(cruces)}
                alerta={cruces > 0}
            >
                {cruces > 0 && lectura ? null : cruces > 0 ? (
                    <Link
                        href={duplicados.url()}
                        className="w-fit rounded-full bg-alerta-fondo px-3 py-1 text-sm font-semibold text-alerta"
                    >
                        Revisar
                    </Link>
                ) : (
                    <p className="text-sm text-ok">Sin cruces pendientes</p>
                )}
            </Cifra>
            <Cifra
                titulo="Mesas con testigo"
                valor={
                    mesas.definidas > 0
                        ? `${num(mesas.con_testigo)} / ${num(mesas.definidas)}`
                        : '—'
                }
            >
                {mesas.definidas > 0 ? (
                    <Barrita
                        valor={mesas.con_testigo}
                        maximo={mesas.definidas}
                        etiqueta={`${num(mesas.con_testigo)} de ${num(mesas.definidas)} mesas con testigo`}
                    />
                ) : (
                    <p className="text-sm text-suave">Sin mesas definidas</p>
                )}
                {!lectura && (
                    <Link href={testigos.url()} className={enlace}>
                        Ver testigos
                    </Link>
                )}
            </Cifra>
        </div>
    );
}

/** Gráfica con período elegible; cambiarlo no pide datos (los 30 días ya llegaron). */
function RegistrosPorDia({
    dias,
}: {
    dias: PropsInicio['resumen']['por_dia'];
}) {
    const [periodo, setPeriodo] = useState<Periodo>(14);
    const mostrados = dias.slice(-periodo);
    const promedio = Math.round(
        mostrados.reduce((suma, d) => suma + d.registros, 0) / periodo,
    );

    return (
        <section
            aria-labelledby="titulo-dias"
            className={cn(tarjeta, 'grid content-start gap-3')}
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 id="titulo-dias" className="font-semibold">
                    Registros por día
                </h2>
                <NativeSelect
                    aria-label="Período"
                    value={periodo}
                    onChange={(e) =>
                        setPeriodo(Number(e.target.value) as Periodo)
                    }
                >
                    {PERIODOS.map((dias) => (
                        <option key={dias} value={dias}>
                            {`Últimos ${dias} días`}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <p className="text-sm text-suave">{`Promedio: ${num(promedio)} por día`}</p>
            <GraficaDias dias={mostrados} promedio={promedio} />
        </section>
    );
}

function Barrios({ barrios }: { barrios?: Primeras<BarrioInicio> }) {
    if (!barrios || barrios.filas.length === 0) {
        return (
            <p className="text-sm text-suave">
                Aún no hay personas con barrio.
            </p>
        );
    }

    const maximo = barrios.filas[0].personas;
    // Un nombre repetido (el mismo barrio en dos municipios) lleva su municipio.
    const nombres = barrios.filas.map((f) => f.barrio.toLocaleLowerCase('es'));
    const etiqueta = (fila: BarrioInicio, i: number) =>
        nombres.indexOf(nombres[i]) === nombres.lastIndexOf(nombres[i])
            ? fila.barrio
            : `${fila.barrio} · ${fila.municipio}`;

    return (
        <ul className="grid gap-3">
            {barrios.filas.map((fila, i) => (
                <li
                    key={`${fila.barrio}|${fila.municipio}`}
                    className="grid gap-1"
                >
                    <div className="flex justify-between gap-3 text-sm">
                        <span className="truncate">{etiqueta(fila, i)}</span>
                        <span className="font-semibold tabular-nums">
                            {num(fila.personas)}
                        </span>
                    </div>
                    <Barrita
                        valor={fila.personas}
                        maximo={maximo}
                        etiqueta={`${etiqueta(fila, i)}: ${num(fila.personas)} personas`}
                    />
                </li>
            ))}
        </ul>
    );
}

function Estado({ activo }: { activo: boolean }) {
    return (
        <Chip variante={activo ? 'ok' : 'sinmesa'}>
            {activo ? 'Activo' : 'Inactivo'}
        </Chip>
    );
}

function Lideres({
    lideres,
    admin,
    hoy,
}: {
    lideres?: Primeras<LiderInicio>;
    admin: boolean;
    hoy: string;
}) {
    if (!lideres || lideres.filas.length === 0) {
        return <p className="text-sm text-suave">Aún no hay líderes.</p>;
    }

    return (
        <>
            {/* Celular: una tarjeta por líder. */}
            <ul className="grid gap-2 md:hidden">
                {lideres.filas.map((fila) => (
                    <li
                        key={fila.codigo}
                        className="grid gap-1 rounded-lg border border-borde p-3"
                    >
                        <div className="flex items-center justify-between gap-2">
                            <span className="font-medium">
                                <span className="font-mono text-sm text-suave">
                                    {fila.codigo}
                                </span>{' '}
                                {fila.nombre}
                            </span>
                            <Estado activo={fila.activo} />
                        </div>
                        {admin && fila.coordinador && (
                            <p className="text-sm text-suave">
                                {fila.coordinador}
                            </p>
                        )}
                        <p className="text-sm">
                            {`${num(fila.registros)} referidos · ${num(fila.duplicados)} duplicados · ${haceCuanto(fila.ultimo_registro, hoy)}`}
                        </p>
                    </li>
                ))}
            </ul>

            <table className="hidden w-full text-sm md:table">
                <thead>
                    <tr className="border-b border-borde text-left text-xs text-suave uppercase">
                        <th scope="col" className="py-2 pr-3">
                            Código
                        </th>
                        <th scope="col" className="py-2 pr-3">
                            Líder
                        </th>
                        {admin && (
                            <th scope="col" className="py-2 pr-3">
                                Coordinador
                            </th>
                        )}
                        <th scope="col" className="py-2 pr-3 text-right">
                            Referidos
                        </th>
                        <th scope="col" className="py-2 pr-3 text-right">
                            Duplicados
                        </th>
                        <th scope="col" className="py-2 pr-3">
                            Último registro
                        </th>
                        <th scope="col" className="py-2">
                            Estado
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {lideres.filas.map((fila) => (
                        <tr
                            key={fila.codigo}
                            className="border-b border-borde last:border-0"
                        >
                            <td className="py-2 pr-3 font-mono">
                                {fila.codigo}
                            </td>
                            <td className="py-2 pr-3">{fila.nombre}</td>
                            {admin && (
                                <td className="py-2 pr-3 text-suave">
                                    {fila.coordinador ?? '—'}
                                </td>
                            )}
                            <td className="py-2 pr-3 text-right tabular-nums">
                                {num(fila.registros)}
                            </td>
                            <td className="py-2 pr-3 text-right tabular-nums">
                                {num(fila.duplicados)}
                            </td>
                            <td className="py-2 pr-3">
                                {haceCuanto(fila.ultimo_registro, hoy)}
                            </td>
                            <td className="py-2">
                                <Estado activo={fila.activo} />
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}

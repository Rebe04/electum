import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import Chip from '@/components/chip';
import BarriosMetas from '@/components/consultas/barrios-metas';
import ConfiguracionConsulta from '@/components/consultas/configuracion-consulta';
import FiltrosResultados from '@/components/consultas/filtros-resultados';
import MapaResultados from '@/components/consultas/mapa-resultados';
import ResultadosConsulta from '@/components/consultas/resultados-consulta';
import SelloInterno from '@/components/consultas/sello-interno';
import TrabajoCampo from '@/components/consultas/trabajo-campo';
import { PESTANAS, recordarPestana } from '@/lib/consultas';
import { cn } from '@/lib/utils';
import { exportar, index, show } from '@/routes/consultas';
import type {
    CampoConsulta,
    ConsultaDetalle,
    FiltrosConsulta,
    MapaResultados as DatosMapa,
    MetasConsulta,
    OpcionBarrio,
    PestanaConsulta,
    ResultadosConsulta as DatosResultados,
} from '@/types/consultas';

type Props = {
    pestana: PestanaConsulta;
    /** Pestañas que puede ver (el candidato, solo Resultados y Mapa: RF-CAN-02). */
    pestanas?: PestanaConsulta[];
    consulta: ConsultaDetalle;
    campo?: CampoConsulta | null;
    metas?: MetasConsulta | null;
    resultados?: DatosResultados | null;
    mapa?: DatosMapa | null;
    filtros?: FiltrosConsulta;
    barrios_filtro?: OpcionBarrio[];
};

// RF-CON-02 · doc 06 §5.15: la consulta por pestañas (`?pestana=`).
export default function ConsultasShow({
    pestana,
    pestanas,
    consulta,
    campo,
    metas,
    resultados,
    mapa,
    filtros,
    barrios_filtro,
}: Props) {
    const errores = usePage().props.errors ?? {};
    const barra = useRef<HTMLElement>(null);
    useEffect(() => recordarPestana(pestana), [pestana]);
    // En el celular las pestañas no caben: la activa se trae a la vista.
    useEffect(() => {
        barra.current
            ?.querySelector('[aria-current="page"]')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
    }, [pestana]);

    const estilo = (actual: boolean) =>
        cn(
            'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
            actual
                ? 'border-consulta bg-consulta text-white'
                : 'border-borde bg-superficie text-texto hover:bg-consulta-fondo',
        );

    return (
        <>
            <Head title={consulta.nombre} />

            <div className="grid gap-4">
                <Link
                    href={index.url()}
                    className="w-fit text-sm font-semibold text-primario"
                >
                    ‹ Todas las consultas
                </Link>
                <SelloInterno />
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="font-semibold">{consulta.nombre}</h1>
                    <Chip
                        variante={
                            consulta.estado === 'abierta' ? 'ok' : 'sinmesa'
                        }
                    >
                        {consulta.estado === 'abierta' ? 'Abierta' : 'Cerrada'}
                    </Chip>
                </div>

                <nav
                    ref={barra}
                    aria-label="Pestañas de la consulta"
                    className="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0"
                >
                    {PESTANAS.filter(
                        (p) => !pestanas || pestanas.includes(p.id),
                    ).map((p) => (
                        <Link
                            key={p.id}
                            href={show.url(consulta.id, {
                                query: {
                                    pestana: p.id,
                                    // Resultados y Mapa comparten los filtros (RF-CON-09).
                                    ...((p.id === 'resultados' ||
                                        p.id === 'mapa') &&
                                        filtros && {
                                            ...(filtros.barrio && {
                                                barrio: filtros.barrio,
                                            }),
                                            ...(filtros.desde && {
                                                desde: filtros.desde,
                                            }),
                                            ...(filtros.hasta && {
                                                hasta: filtros.hasta,
                                            }),
                                        }),
                                },
                            })}
                            aria-current={p.id === pestana ? 'page' : undefined}
                            className={estilo(p.id === pestana)}
                            preserveScroll
                        >
                            {p.titulo}
                        </Link>
                    ))}
                </nav>

                {(pestana === 'resultados' || pestana === 'mapa') &&
                    resultados &&
                    filtros && (
                        <FiltrosResultados
                            key={`${consulta.id}-${pestana}`}
                            consultaId={consulta.id}
                            pestana={pestana}
                            filtros={filtros}
                            barrios={barrios_filtro ?? []}
                            errores={errores}
                            descarga={exportar.url(consulta.id, {
                                query: {
                                    ...(filtros.barrio && {
                                        barrio: filtros.barrio,
                                    }),
                                    ...(filtros.desde && {
                                        desde: filtros.desde,
                                    }),
                                    ...(filtros.hasta && {
                                        hasta: filtros.hasta,
                                    }),
                                },
                            })}
                        />
                    )}
                {pestana === 'resultados' && resultados && (
                    <ResultadosConsulta
                        consultaId={consulta.id}
                        resultados={resultados}
                        filtros={
                            filtros ?? {
                                barrio: null,
                                desde: null,
                                hasta: null,
                            }
                        }
                        candidatos={
                            consulta.preguntas.find((p) => p.principal)
                                ?.opciones ?? []
                        }
                    />
                )}
                {pestana === 'mapa' && resultados && (
                    <MapaResultados
                        mapa={mapa ?? null}
                        reforzar={resultados.reforzar}
                        conPrincipal={resultados.pregunta_principal !== null}
                    />
                )}
                {pestana === 'campo' && campo && (
                    <TrabajoCampo consultaId={consulta.id} campo={campo} />
                )}
                {pestana === 'metas' && metas && (
                    <BarriosMetas
                        key={consulta.id}
                        consultaId={consulta.id}
                        metas={metas}
                    />
                )}
                {pestana === 'configuracion' && (
                    <ConfiguracionConsulta
                        key={consulta.id}
                        consulta={consulta}
                    />
                )}
            </div>
        </>
    );
}

import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import { BotonFiltros, PillsFiltros } from '@/components/filtros-plegables';
import GraficaDias from '@/components/informes/grafica-dias';
import TablaInforme from '@/components/informes/tabla-informe';
import Kpi from '@/components/kpi';
import SelectoresFiltro from '@/components/selectores-filtro';
import { Button } from '@/components/ui/button';
import { filtrosAplicados } from '@/lib/registros';
import { cn } from '@/lib/utils';
import { exportar } from '@/routes';
import { index } from '@/routes/informes';
import { index as registros } from '@/routes/referidos';
import type {
    FiltrosInforme,
    PestanaInforme,
    ResumenInforme,
    TablaDeInforme,
} from '@/types/informes';
import type { CatalogosRegistros } from '@/types/referidos';

type Props = {
    tipo: string;
    tipos: PestanaInforme[];
    filtros: FiltrosInforme;
    catalogos: CatalogosRegistros;
    resumen: ResumenInforme | null;
    tabla: TablaDeInforme | null;
};

/** Lo que cambia al pasar de pestaña o de filtro; las opciones de los filtros no se vuelven a pedir. */
const PARCIAL = ['resumen', 'tabla', 'tipo', 'filtros'];

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** Filtros aplicados (y la pestaña, salvo el resumen), como van en la URL. */
function consulta(
    filtros: FiltrosInforme,
    tipo?: string,
): Record<string, string | number> {
    const query: Record<string, string | number> = {};

    if (tipo && tipo !== 'resumen') {
        query.tipo = tipo;
    }

    for (const [clave, valor] of Object.entries(filtros)) {
        if (valor !== null) {
            query[clave] = valor;
        }
    }

    return query;
}

// RF-INF-01…04 · doc 06 §5.6. El alcance (RN-02) y qué informes ve cada rol los decide el servidor.
export default function InformesIndex({
    tipo,
    tipos,
    filtros,
    catalogos,
    resumen,
    tabla,
}: Props) {
    const { auth } = usePage().props;
    const supervisor = auth.can.supervisar === true;
    const admin = auth.can.administrar === true;
    const titulo = supervisor ? 'Informes' : 'Mi resumen';
    // Cerrados al entrar (más espacio para el informe); lo aplicado se ve en las pills.
    const [abierto, setAbierto] = useState(false);
    const aplicados = filtrosAplicados(
        {
            q: '',
            sin_mesa: false,
            duplicados: false,
            telefono_repetido: false,
            estado: 'activo',
            ...filtros,
        },
        catalogos,
    );

    function filtrar(cambios: Partial<FiltrosInforme>) {
        router.get(index.url(), consulta({ ...filtros, ...cambios }, tipo), {
            only: PARCIAL,
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title={titulo} />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <h1 className="font-semibold">{titulo}</h1>
                    {supervisor && (
                        <div className="flex flex-wrap gap-2">
                            {tipo !== 'resumen' && (
                                <Button asChild variant="outline">
                                    <a
                                        href={exportar.url(tipo, {
                                            query: consulta(filtros),
                                        })}
                                    >
                                        <Download aria-hidden="true" />
                                        Este informe (Excel)
                                    </a>
                                </Button>
                            )}
                            <Button asChild variant="outline">
                                <a
                                    href={exportar.url('completo', {
                                        query: consulta(filtros),
                                    })}
                                >
                                    <Download aria-hidden="true" />
                                    Todo en Excel
                                </a>
                            </Button>
                        </div>
                    )}
                </div>

                <nav
                    aria-label="Informes"
                    className="-mx-4 overflow-x-auto px-4"
                >
                    <ul className="flex w-max gap-2">
                        {tipos.map((t) => (
                            <li key={t.tipo}>
                                <Link
                                    href={index.url({
                                        query: consulta(filtros, t.tipo),
                                    })}
                                    only={PARCIAL}
                                    preserveState
                                    preserveScroll
                                    aria-current={
                                        t.tipo === tipo ? 'page' : undefined
                                    }
                                    className={cn(
                                        'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
                                        t.tipo === tipo
                                            ? 'border-primario bg-primario text-white'
                                            : 'border-borde bg-superficie text-texto hover:bg-info-fondo',
                                    )}
                                >
                                    {t.etiqueta}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </nav>

                <section
                    aria-label="Filtros"
                    className={cn(tarjeta, 'grid gap-3')}
                >
                    <BotonFiltros
                        abierto={abierto}
                        aplicados={aplicados.length}
                        onAlternar={() => setAbierto((valor) => !valor)}
                    />
                    {aplicados.length > 0 && (
                        <PillsFiltros
                            aplicados={aplicados}
                            onQuitar={filtrar}
                            onLimpiar={() =>
                                filtrar({
                                    municipio: null,
                                    puesto: null,
                                    barrio: null,
                                    lider: null,
                                    coordinador: null,
                                })
                            }
                        />
                    )}
                    {abierto && (
                        <div
                            id="panel-filtros"
                            className="grid gap-3 border-t border-borde pt-3 sm:grid-cols-2 lg:grid-cols-5"
                        >
                            <SelectoresFiltro
                                filtros={filtros}
                                catalogos={catalogos}
                                supervisor={supervisor}
                                admin={admin}
                                onCambiar={filtrar}
                            />
                        </div>
                    )}
                </section>

                {resumen && <Resumen resumen={resumen} />}
                {tabla && (
                    <TablaInforme
                        tabla={tabla}
                        exporta={supervisor}
                        verTodas={
                            tipo === 'sin_mesa'
                                ? {
                                      texto: 'Verlas todas en Mis registros (filtro "Sin mesa").',
                                      href: registros.url({
                                          query: { sin_mesa: 1 },
                                      }),
                                  }
                                : undefined
                        }
                    />
                )}
            </div>
        </>
    );
}

/** RF-INF-02: cifras y gráfica de los últimos 30 días. */
function Resumen({ resumen }: { resumen: ResumenInforme }) {
    return (
        <>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                <Kpi valor={resumen.personas} texto="Personas únicas" />
                <Kpi valor={resumen.registros} texto="Registros" />
                <Kpi valor={resumen.hoy} texto="Registrados hoy" />
                <Kpi valor={resumen.ultimos_7_dias} texto="Últimos 7 días" />
                <Kpi
                    valor={resumen.personas_duplicadas}
                    texto="Personas duplicadas"
                    alerta={resumen.personas_duplicadas > 0}
                />
                <Kpi valor={resumen.sin_mesa} texto="Sin mesa" />
                {resumen.equipo && (
                    <>
                        <Kpi
                            valor={resumen.equipo.con_registros}
                            de={resumen.equipo.total}
                            texto="Líderes con registros"
                        />
                        <Kpi
                            valor={resumen.equipo.activos_24h}
                            texto="Líderes activos (24 h)"
                        />
                    </>
                )}
            </div>
            <section
                aria-label="Registros por día"
                className={cn(tarjeta, 'grid gap-2')}
            >
                <h2 className="font-semibold">
                    Registros por día (últimos 30 días)
                </h2>
                <GraficaDias dias={resumen.por_dia} />
            </section>
        </>
    );
}

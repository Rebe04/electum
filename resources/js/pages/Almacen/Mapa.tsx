import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import VolverAlmacen from '@/components/almacen/volver-almacen';
import Kpi from '@/components/kpi';
import MapaNivel from '@/components/mapa/mapa-nivel';
import RankingMapa from '@/components/mapa/ranking-mapa';
import type { FilaRanking } from '@/components/mapa/ranking-mapa';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { TEXTOS_UNIDADES } from '@/lib/mapa';
import { cn } from '@/lib/utils';
import { mapa } from '@/routes/almacen';
import type { ClaveNivel, DatosMapa, NivelMapa } from '@/types/mapa';

type Props = {
    niveles: NivelMapa[];
    municipio: { departamento: string; nombre: string };
    insumo: number | null;
    insumos: { id: number; nombre: string }[];
    /** Formato del mapa de la campaña: `referidos` son unidades y `lideres`, personas. */
    datos: Omit<DatosMapa, 'puestos'> & { sin_lugar: number };
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';
const VACIO = 'Aún no hay entregas.';

// RF-ALM-10: dónde quedaron los insumos entregados (admin), con los mapas del municipio.
export default function AlmacenMapa({
    niveles,
    municipio,
    insumo,
    insumos,
    datos,
}: Props) {
    const [elegido, setElegido] = useState<ClaveNivel | null>(
        niveles[0]?.clave ?? null,
    );
    const actual =
        niveles.find((n) => n.clave === elegido) ?? niveles[0] ?? null;
    const completos = { ...datos, puestos: [] };

    function filtrar(valor: string) {
        router.get(mapa.url(), valor === '' ? {} : { insumo: valor }, {
            only: ['datos', 'insumo'],
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    const filas = (clave: ClaveNivel | null): FilaRanking[] => {
        if (clave === 'veredas') {
            return [
                { nombre: 'Casco urbano', valor: datos.casco ?? 0 },
                ...(datos.veredas ?? []).map((v) => ({
                    nombre: v.nombre,
                    valor: v.referidos,
                })),
            ]
                .filter((f) => f.valor > 0)
                .sort((a, b) => b.valor - a.valor)
                .slice(0, 10);
        }

        if (clave === 'barrios') {
            return datos.barrios
                .slice(0, 10)
                .map((b) => ({ nombre: b.nombre, valor: b.referidos }));
        }

        return datos.municipios.slice(0, 10).map((m) => ({
            nombre:
                m.departamento === municipio.departamento
                    ? m.municipio
                    : `${m.municipio} (${m.departamento})`,
            valor: m.referidos,
        }));
    };

    return (
        <>
            <Head title="Mapa de entregas" />

            <div className="grid gap-4">
                <VolverAlmacen />
                <div className="grid gap-1">
                    <h1 className="font-semibold">Mapa de entregas</h1>
                    <p className="text-sm text-suave">
                        Dónde quedaron los insumos entregados, según el lugar de
                        quien los recibió.
                    </p>
                </div>

                <section
                    aria-label="Filtros"
                    className={cn(tarjeta, 'grid gap-1.5 sm:max-w-sm')}
                >
                    <Label htmlFor="mapa-insumo">Insumo</Label>
                    <NativeSelect
                        id="mapa-insumo"
                        value={insumo ?? ''}
                        onChange={(e) => filtrar(e.target.value)}
                    >
                        <option value="">Todos los insumos</option>
                        {insumos.map((i) => (
                            <option key={i.id} value={i.id}>
                                {i.nombre}
                            </option>
                        ))}
                    </NativeSelect>
                </section>

                <div className="grid grid-cols-2 gap-3 sm:max-w-md">
                    <Kpi valor={datos.total} texto="Unidades entregadas" />
                    <Kpi valor={datos.sin_lugar} texto="Sin lugar" />
                </div>

                {actual === null ? (
                    <div className={cn(tarjeta, 'grid gap-4')}>
                        <p className="text-sm text-suave">
                            No hay mapa cargado para {municipio.nombre}.
                        </p>
                        <RankingMapa
                            titulo="Por municipio"
                            filas={filas('departamento')}
                            vacio={VACIO}
                        />
                        <RankingMapa
                            titulo="Por barrio"
                            filas={filas('barrios')}
                            vacio={VACIO}
                        />
                    </div>
                ) : (
                    <>
                        {niveles.length > 1 && (
                            <div
                                role="tablist"
                                aria-label="Nivel del mapa"
                                className="-mx-4 overflow-x-auto px-4"
                            >
                                <div className="flex w-max gap-2">
                                    {niveles.map((n) => (
                                        <button
                                            key={n.clave}
                                            type="button"
                                            role="tab"
                                            aria-selected={
                                                n.clave === actual.clave
                                            }
                                            onClick={() => setElegido(n.clave)}
                                            className={cn(
                                                'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
                                                n.clave === actual.clave
                                                    ? 'border-primario bg-primario text-white'
                                                    : 'border-borde bg-superficie text-texto hover:bg-info-fondo',
                                            )}
                                        >
                                            {n.titulo}
                                        </button>
                                    ))}
                                </div>
                            </div>
                        )}

                        <div className="grid gap-4 min-[960px]:grid-cols-[minmax(0,1fr)_320px]">
                            <section
                                aria-label={actual.titulo}
                                className={tarjeta}
                            >
                                <MapaNivel
                                    key={actual.clave}
                                    nivel={actual}
                                    datos={completos}
                                    municipio={municipio.nombre}
                                    textos={TEXTOS_UNIDADES}
                                    className="max-h-[460px] lg:max-h-[560px]"
                                />
                            </section>
                            <aside
                                aria-label="Resumen del nivel"
                                className={cn(
                                    tarjeta,
                                    'grid content-start gap-4',
                                )}
                            >
                                <RankingMapa
                                    titulo={
                                        actual.clave === 'departamento'
                                            ? 'Por municipio'
                                            : actual.clave === 'veredas'
                                              ? 'Casco urbano y veredas'
                                              : 'Barrios'
                                    }
                                    filas={filas(actual.clave)}
                                    vacio={VACIO}
                                />
                            </aside>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

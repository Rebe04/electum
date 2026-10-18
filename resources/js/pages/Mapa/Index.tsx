import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Kpi from '@/components/kpi';
import MapaNivel from '@/components/mapa/mapa-nivel';
import RankingMapa from '@/components/mapa/ranking-mapa';
import type { FilaRanking } from '@/components/mapa/ranking-mapa';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { num } from '@/lib/formato';
import { primeras } from '@/lib/mapa';
import { cn } from '@/lib/utils';
import { index } from '@/routes/mapa';
import type {
    ClaveNivel,
    DatosMapa,
    FiltrosMapa,
    NivelMapa,
    PersonaFiltro,
} from '@/types/mapa';

type Props = {
    nivel: ClaveNivel | null;
    niveles: NivelMapa[];
    municipio: { departamento: string; nombre: string };
    filtros: FiltrosMapa;
    datos: DatosMapa;
    coordinadores: PersonaFiltro[];
    lideres: PersonaFiltro[];
};

const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** Lo que cambia con los filtros; los niveles y los coordinadores no se vuelven a pedir. */
const PARCIAL = ['datos', 'filtros', 'lideres'];

const numero = (valor: string): number | null =>
    valor === '' ? null : Number(valor);

function persona(p: PersonaFiltro): string {
    return `${p.codigo} · ${p.nombre}${p.activo ? '' : ' (inactivo)'}`;
}

// RF-MAP-01…04 · doc 06 §5.14. El alcance (RN-02) y los niveles disponibles los decide el servidor.
export default function MapaIndex({
    nivel,
    niveles,
    municipio,
    filtros,
    datos,
    coordinadores,
    lideres,
}: Props) {
    const { auth } = usePage().props;
    const admin = auth.can.administrar === true;
    // El nivel se recuerda mientras la página esté abierta; si ya no existe, el primero.
    const [elegido, setElegido] = useState<ClaveNivel | null>(nivel);
    const actual =
        niveles.find((n) => n.clave === elegido) ?? niveles[0] ?? null;

    function filtrar(cambios: Partial<FiltrosMapa>) {
        const nuevos = { ...filtros, ...cambios };
        const query: Record<string, number | string> = {};

        if (nuevos.coordinador !== null) {
            query.coordinador = nuevos.coordinador;
        }
        if (nuevos.lider !== null) {
            query.lider = nuevos.lider;
        }
        if (actual) {
            query.nivel = actual.clave;
        }

        router.get(index.url(), query, {
            only: PARCIAL,
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title="Mapa de la campaña" />

            <div className="grid gap-4">
                <div className="grid gap-1">
                    <h1 className="font-semibold">Mapa de la campaña</h1>
                    <p className="text-sm text-suave">
                        Cada zona se colorea según cuántos referidos tiene.
                        Toque una zona para ver el detalle. Solo se muestran
                        totales: la app no guarda direcciones.
                    </p>
                </div>

                <section
                    aria-label="Filtros"
                    className={cn(
                        tarjeta,
                        'grid gap-3 sm:grid-cols-2 lg:grid-cols-3',
                    )}
                >
                    {admin && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="mapa-coordinador">
                                Coordinador
                            </Label>
                            <NativeSelect
                                id="mapa-coordinador"
                                value={filtros.coordinador ?? ''}
                                // Al cambiar de coordinador se limpia el líder.
                                onChange={(e) =>
                                    filtrar({
                                        coordinador: numero(e.target.value),
                                        lider: null,
                                    })
                                }
                            >
                                <option value="">
                                    Todos los coordinadores
                                </option>
                                {coordinadores.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {persona(c)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                    )}
                    <div className="grid gap-1.5">
                        <Label htmlFor="mapa-lider">Líder</Label>
                        <NativeSelect
                            id="mapa-lider"
                            value={filtros.lider ?? ''}
                            onChange={(e) =>
                                filtrar({ lider: numero(e.target.value) })
                            }
                        >
                            <option value="">Todos los líderes</option>
                            {lideres.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {persona(l)}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </section>

                {actual === null ? (
                    <SinMapa municipio={municipio} datos={datos} />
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

                        {actual.clave !== 'departamento' &&
                            datos.no_ubicados &&
                            datos.no_ubicados.total > 0 && (
                                <NoUbicados {...datos.no_ubicados} />
                            )}

                        <div className="grid gap-4 min-[960px]:grid-cols-[minmax(0,1fr)_320px]">
                            <section
                                aria-label={actual.titulo}
                                className={tarjeta}
                            >
                                <MapaNivel
                                    key={actual.clave}
                                    nivel={actual}
                                    datos={datos}
                                    municipio={municipio.nombre}
                                    className={
                                        actual.clave === 'barrios'
                                            ? 'max-h-[460px] lg:max-h-[560px]'
                                            : 'max-h-[360px] lg:max-h-[460px]'
                                    }
                                />
                            </section>
                            <aside
                                aria-label="Resumen del nivel"
                                className={cn(
                                    tarjeta,
                                    'grid content-start gap-4',
                                )}
                            >
                                <Panel
                                    clave={actual.clave}
                                    municipio={municipio}
                                    datos={datos}
                                />
                            </aside>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

/** "{n} barrio(s) o vereda(s) de la lista no se encontraron en el plano: …" (RF-MAP-03). */
function NoUbicados({ total, nombres }: { total: number; nombres: string[] }) {
    return (
        <p
            role="note"
            className="rounded-control bg-alerta-fondo px-3 py-2 text-sm text-alerta"
        >
            {`${num(total)} ${total === 1 ? 'barrio o vereda' : 'barrios o veredas'} de la lista no se encontraron en el plano: ${nombres.join(', ')}${total > nombres.length ? '…' : ''}. Revise que el nombre en Listas sea igual al del mapa.`}
        </p>
    );
}

function dondeVotan(datos: DatosMapa, departamento: string): FilaRanking[] {
    return datos.municipios.slice(0, 10).map((m) => ({
        nombre:
            m.departamento === departamento
                ? m.municipio
                : `${m.municipio} (${m.departamento})`,
        valor: m.referidos,
    }));
}

function puestos(datos: DatosMapa): FilaRanking[] {
    return datos.puestos.map((p) => ({ nombre: p.puesto, valor: p.referidos }));
}

function barrios(datos: DatosMapa): FilaRanking[] {
    return datos.barrios
        .slice(0, 10)
        .map((b) => ({ nombre: b.nombre, valor: b.referidos }));
}

/** Cifras y rankings del nivel: la alternativa textual del mapa (RF-MAP-03). */
function Panel({
    clave,
    municipio,
    datos,
}: {
    clave: ClaveNivel;
    municipio: { departamento: string; nombre: string };
    datos: DatosMapa;
}) {
    if (clave === 'departamento') {
        const fuera = datos.municipios
            .filter((m) => m.departamento !== municipio.departamento)
            .reduce((suma, m) => suma + m.referidos, 0);

        return (
            <>
                <div className="grid grid-cols-2 gap-3">
                    <Kpi valor={datos.total} texto="Referidos" />
                    <Kpi
                        // Los del departamento: los de afuera van en la nota.
                        valor={
                            datos.municipios.filter(
                                (m) =>
                                    m.departamento === municipio.departamento,
                            ).length
                        }
                        texto="Municipios con gente"
                    />
                </div>
                <RankingMapa
                    titulo="Dónde votan (municipio)"
                    filas={dondeVotan(datos, municipio.departamento)}
                />
                {fuera > 0 && (
                    <p className="text-sm text-suave">
                        {fuera === 1
                            ? `1 referido vota fuera del ${municipio.departamento}.`
                            : `${num(fuera)} referidos votan fuera del ${municipio.departamento}.`}
                    </p>
                )}
            </>
        );
    }

    if (clave === 'veredas') {
        const casco = datos.casco ?? 0;
        const veredas = datos.veredas ?? [];
        const filaCasco: FilaRanking = { nombre: 'Casco urbano', valor: casco };
        const filas = [
            filaCasco,
            ...veredas.map((v) => ({ nombre: v.nombre, valor: v.referidos })),
        ].sort((a, b) => b.valor - a.valor);

        return (
            <>
                <div className="grid grid-cols-2 gap-3">
                    <Kpi
                        valor={
                            casco +
                            veredas.reduce((suma, v) => suma + v.referidos, 0)
                        }
                        texto={`Referidos en ${municipio.nombre}`}
                    />
                    <Kpi valor={veredas.length} texto="Veredas con gente" />
                </div>
                <RankingMapa
                    titulo="Casco urbano y veredas"
                    filas={primeras(filas, filaCasco)}
                />
            </>
        );
    }

    return (
        <>
            <div className="grid grid-cols-2 gap-3">
                <Kpi valor={datos.casco ?? 0} texto="Referidos en el casco" />
                <Kpi valor={datos.barrios.length} texto="Barrios con gente" />
            </div>
            <RankingMapa titulo="Barrios" filas={barrios(datos)} />
            {datos.puestos.length > 0 && (
                <RankingMapa
                    titulo={`Puestos donde más votan (${municipio.nombre})`}
                    filas={puestos(datos)}
                />
            )}
        </>
    );
}

/** Sin archivos de mapa: el aviso y los rankings (RF-MAP-04). */
function SinMapa({
    municipio,
    datos,
}: {
    municipio: { departamento: string; nombre: string };
    datos: DatosMapa;
}) {
    return (
        <>
            <p
                role="note"
                className="rounded-control bg-info-fondo px-3 py-2 text-sm text-info"
            >
                No hay mapa cargado para {municipio.nombre}.
            </p>
            <div className={cn(tarjeta, 'grid gap-6 md:grid-cols-3')}>
                <RankingMapa
                    titulo="Dónde votan (municipio)"
                    filas={dondeVotan(datos, municipio.departamento)}
                />
                <RankingMapa titulo="Barrios" filas={barrios(datos)} />
                <RankingMapa
                    titulo={`Puestos donde más votan (${municipio.nombre})`}
                    filas={puestos(datos)}
                    vacio="Aún no hay referidos con puesto."
                />
            </div>
        </>
    );
}

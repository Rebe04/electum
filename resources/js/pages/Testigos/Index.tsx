import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useEffect, useState } from 'react';
import Confirmar from '@/components/confirmar';
import Kpi from '@/components/kpi';
import FormTestigo from '@/components/testigos/form-testigo';
import TarjetaTestigo from '@/components/testigos/tarjeta-testigo';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { mostrarAviso } from '@/lib/avisos';
import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import {
    acceso,
    destroy,
    estado as rutaEstado,
    exportar,
    index,
} from '@/routes/testigos';
import type {
    CatalogosTestigos,
    CoberturaMesas,
    EstadoTestigos,
    FilaTestigo,
    FiltrosTestigos,
} from '@/types/testigos';

type Props = {
    vista: 'lista' | 'cobertura';
    filtros: FiltrosTestigos;
    filas: FilaTestigo[];
    cobertura: CoberturaMesas | null;
    catalogos: CatalogosTestigos;
};

type Accion =
    | { tipo: 'nuevo' }
    | { tipo: 'editar' | 'acceso' | 'eliminar'; fila: FilaTestigo };

const ESPERA_BUSQUEDA = 300;
const tarjeta = 'rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4';

/** Filtros en la URL; los predeterminados no se envían. */
function consulta(filtros: FiltrosTestigos): Record<string, string | number> {
    return {
        ...(filtros.q && { q: filtros.q }),
        ...(filtros.puesto && { puesto: filtros.puesto }),
        ...(filtros.responsabilidad && {
            responsabilidad: filtros.responsabilidad,
        }),
        ...(filtros.estado !== 'activos' && { estado: filtros.estado }),
        ...(filtros.sin_mesa && { sin_mesa: 1 }),
    };
}

/** Una acción sobre un testigo; un rechazo del servidor llega como aviso de error. */
function visitar(
    metodo: 'post' | 'delete',
    url: string,
    datos: { activo?: boolean } = {},
): Promise<boolean> {
    return new Promise((terminar) => {
        const opciones = {
            preserveScroll: true,
            onError: (errores: Record<string, string>) => {
                const [mensaje] = Object.values(errores);
                if (mensaje) {
                    mostrarAviso({ tipo: 'error', mensaje });
                }
            },
            onFinish: () => terminar(true),
        };

        if (metodo === 'post') {
            router.post(url, datos, opciones);
        } else {
            router.delete(url, opciones);
        }
    });
}

// RF-TES-03…09 · doc 06 §5.9. El alcance (RN-04) lo aplica el servidor; la cobertura es de toda la campaña.
export default function TestigosIndex({
    vista,
    filtros,
    filas,
    cobertura,
    catalogos,
}: Props) {
    const admin = usePage().props.auth.can.administrar === true;
    const [accion, setAccion] = useState<Accion | null>(null);
    const [q, setQ] = useState(filtros.q);
    const cerrar = () => setAccion(null);

    function filtrar(cambios: Partial<FiltrosTestigos>) {
        router.get(index.url(), consulta({ ...filtros, q, ...cambios }), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    useEffect(() => {
        if (q.trim().replace(/\s+/g, ' ') === filtros.q) {
            return;
        }
        const espera = setTimeout(() => filtrar({ q }), ESPERA_BUSQUEDA);

        return () => clearTimeout(espera);
    }, [q, filtros]);

    const pestana = (actual: boolean) =>
        cn(
            'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
            actual
                ? 'border-primario bg-primario text-white'
                : 'border-borde bg-superficie text-texto hover:bg-info-fondo',
        );

    return (
        <>
            <Head title="Testigos electorales" />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-semibold">Testigos electorales</h1>
                        {!admin && (
                            <p className="text-sm text-suave">
                                Usted ve los testigos que ha registrado. La
                                cobertura de mesas muestra a todos los testigos
                                de la campaña.
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline">
                            <a href={exportar.url()}>
                                <Download aria-hidden="true" />
                                Excel
                            </a>
                        </Button>
                        <Button onClick={() => setAccion({ tipo: 'nuevo' })}>
                            + Nuevo testigo
                        </Button>
                    </div>
                </div>

                <nav
                    aria-label="Testigos"
                    className="-mx-4 overflow-x-auto px-4"
                >
                    <ul className="flex w-max gap-2">
                        <li>
                            <Link
                                href={index.url({ query: consulta(filtros) })}
                                aria-current={
                                    vista === 'lista' ? 'page' : undefined
                                }
                                className={pestana(vista === 'lista')}
                            >
                                Listado de testigos
                            </Link>
                        </li>
                        <li>
                            <Link
                                href={index.url({
                                    query: { vista: 'cobertura' },
                                })}
                                aria-current={
                                    vista === 'cobertura' ? 'page' : undefined
                                }
                                className={pestana(vista === 'cobertura')}
                            >
                                Cobertura de mesas
                            </Link>
                        </li>
                    </ul>
                </nav>

                {vista === 'lista' ? (
                    <>
                        <section
                            aria-label="Filtros"
                            className={cn(
                                tarjeta,
                                'grid gap-3 sm:grid-cols-2 lg:grid-cols-4',
                            )}
                        >
                            <div className="grid gap-1.5 sm:col-span-2 lg:col-span-4">
                                <Label htmlFor="filtro-q" className="sr-only">
                                    Buscar
                                </Label>
                                <Input
                                    id="filtro-q"
                                    type="search"
                                    value={q}
                                    onChange={(e) => setQ(e.target.value)}
                                    placeholder="Buscar por nombre, cédula o teléfono"
                                    autoComplete="off"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="filtro-puesto">Puesto</Label>
                                <NativeSelect
                                    id="filtro-puesto"
                                    value={filtros.puesto ?? ''}
                                    onChange={(e) =>
                                        filtrar({
                                            puesto:
                                                e.target.value === ''
                                                    ? null
                                                    : Number(e.target.value),
                                        })
                                    }
                                >
                                    <option value="">Todos los puestos</option>
                                    {catalogos.puestos.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.nombre}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="filtro-responsabilidad">
                                    Responsabilidad
                                </Label>
                                <NativeSelect
                                    id="filtro-responsabilidad"
                                    value={filtros.responsabilidad ?? ''}
                                    onChange={(e) =>
                                        filtrar({
                                            responsabilidad:
                                                e.target.value === ''
                                                    ? null
                                                    : Number(e.target.value),
                                        })
                                    }
                                >
                                    <option value="">
                                        Todas las responsabilidades
                                    </option>
                                    {catalogos.responsabilidades.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.nombre}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="filtro-estado">Estado</Label>
                                <NativeSelect
                                    id="filtro-estado"
                                    value={filtros.estado}
                                    onChange={(e) =>
                                        filtrar({
                                            estado: e.target
                                                .value as EstadoTestigos,
                                        })
                                    }
                                >
                                    <option value="activos">Activos</option>
                                    <option value="inactivos">Retirados</option>
                                    <option value="todos">Todos</option>
                                </NativeSelect>
                            </div>
                            <div className="flex min-h-11 items-center gap-3 self-end">
                                <Checkbox
                                    id="filtro-sin-mesa"
                                    checked={filtros.sin_mesa}
                                    onCheckedChange={(v) =>
                                        filtrar({ sin_mesa: v === true })
                                    }
                                />
                                <Label
                                    htmlFor="filtro-sin-mesa"
                                    className="font-normal"
                                >
                                    Sin mesa asignada
                                </Label>
                            </div>
                        </section>

                        {filas.length === 0 ? (
                            <p className="rounded-tarjeta bg-superficie p-6 text-center text-suave shadow-tarjeta">
                                No hay testigos con estos filtros.
                            </p>
                        ) : (
                            <ul className="grid items-start gap-3 lg:grid-cols-2">
                                {filas.map((fila) => (
                                    <TarjetaTestigo
                                        key={fila.id}
                                        fila={fila}
                                        acciones={
                                            <>
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Editar ${fila.nombre_completo}`}
                                                    onClick={() =>
                                                        setAccion({
                                                            tipo: 'editar',
                                                            fila,
                                                        })
                                                    }
                                                >
                                                    Editar
                                                </Button>
                                                {fila.activo && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        aria-label={`${fila.acceso ? 'Restablecer acceso' : 'Dar acceso'} a ${fila.nombre_completo}`}
                                                        onClick={() =>
                                                            setAccion({
                                                                tipo: 'acceso',
                                                                fila,
                                                            })
                                                        }
                                                    >
                                                        {fila.acceso
                                                            ? 'Restablecer acceso'
                                                            : 'Dar acceso'}
                                                    </Button>
                                                )}
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`${fila.activo ? 'Retirar' : 'Reactivar'} a ${fila.nombre_completo}`}
                                                    onClick={() =>
                                                        void visitar(
                                                            'post',
                                                            rutaEstado.url(
                                                                fila.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    {fila.activo
                                                        ? 'Retirar'
                                                        : 'Reactivar'}
                                                </Button>
                                                {admin && (
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        className="text-peligro"
                                                        aria-label={`Eliminar a ${fila.nombre_completo}`}
                                                        onClick={() =>
                                                            setAccion({
                                                                tipo: 'eliminar',
                                                                fila,
                                                            })
                                                        }
                                                    >
                                                        Eliminar
                                                    </Button>
                                                )}
                                            </>
                                        }
                                    />
                                ))}
                            </ul>
                        )}
                    </>
                ) : (
                    cobertura && <Cobertura cobertura={cobertura} />
                )}
            </div>

            {(accion?.tipo === 'nuevo' || accion?.tipo === 'editar') && (
                <FormTestigo
                    key={accion.tipo === 'editar' ? accion.fila.id : 'nuevo'}
                    testigo={accion.tipo === 'editar' ? accion.fila : null}
                    catalogos={catalogos}
                    onCerrar={cerrar}
                />
            )}
            <Confirmar
                abierto={accion?.tipo === 'acceso'}
                onCerrar={cerrar}
                titulo={
                    accion?.tipo === 'acceso' && accion.fila.acceso
                        ? 'Restablecer acceso'
                        : 'Dar acceso a la app'
                }
                mensaje={
                    accion?.tipo === 'acceso'
                        ? accion.fila.acceso
                            ? `Se generará una contraseña temporal nueva para ${accion.fila.nombre_completo} y se cerrarán sus sesiones.`
                            : `Se creará un usuario para que ${accion.fila.nombre_completo} reporte el E-14 de sus mesas desde el celular.`
                        : ''
                }
                textoConfirmar="Continuar"
                onConfirmar={() =>
                    accion?.tipo === 'acceso'
                        ? visitar('post', acceso.url(accion.fila.id))
                        : false
                }
            />
            <Confirmar
                abierto={accion?.tipo === 'eliminar'}
                onCerrar={cerrar}
                titulo="Eliminar testigo"
                mensaje={
                    accion?.tipo === 'eliminar'
                        ? `Se borrará definitivamente a ${accion.fila.nombre_completo}.`
                        : ''
                }
                textoConfirmar="Eliminar"
                peligro
                onConfirmar={() =>
                    accion?.tipo === 'eliminar'
                        ? visitar('delete', destroy.url(accion.fila.id))
                        : false
                }
            />
        </>
    );
}

/** RF-TES-08: KPIs y tabla por puesto. */
function Cobertura({ cobertura }: { cobertura: CoberturaMesas }) {
    const { totales, puestos } = cobertura;

    return (
        <>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Kpi valor={totales.testigos} texto="Testigos activos" />
                <Kpi valor={totales.mesas_definidas} texto="Mesas definidas" />
                <Kpi
                    valor={totales.mesas_con_testigo}
                    texto="Mesas con testigo"
                />
                <div className="rounded-tarjeta border border-borde bg-superficie p-3 lg:p-4">
                    <p
                        className={cn(
                            'font-display text-[1.75rem] leading-tight font-semibold tabular-nums lg:text-[2rem]',
                            totales.cobertura !== null &&
                                totales.cobertura < 100
                                ? 'text-alerta'
                                : 'text-texto',
                        )}
                    >
                        {totales.cobertura === null
                            ? '—'
                            : `${num(totales.cobertura)} %`}
                    </p>
                    <p className="text-sm text-suave">Cobertura</p>
                </div>
            </div>
            <section
                aria-label="Cobertura por puesto"
                className={cn(tarjeta, 'grid gap-3')}
            >
                {puestos.length === 0 ? (
                    <p className="py-6 text-center text-suave">
                        No hay puestos de votación cargados.
                    </p>
                ) : (
                    <div
                        className="overflow-x-auto"
                        role="region"
                        aria-label="Cobertura de mesas por puesto"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead>
                                <tr className="border-b border-borde text-left text-suave">
                                    {[
                                        'Puesto',
                                        'Mesas',
                                        'Testigos',
                                        'Cobertura',
                                        'Mesas sin testigo',
                                        'Mesas repetidas',
                                    ].map((t, i) => (
                                        <th
                                            key={t}
                                            scope="col"
                                            className={cn(
                                                'px-2 py-2 font-semibold',
                                                i > 0 && i < 4 && 'text-right',
                                            )}
                                        >
                                            {t}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {puestos.map((p) => (
                                    <tr
                                        key={`${p.municipio}-${p.puesto}`}
                                        className="border-b border-borde"
                                    >
                                        <td className="px-2 py-2">
                                            <span className="font-semibold">
                                                {p.puesto}
                                            </span>
                                            <span className="block text-suave">
                                                {p.municipio}
                                            </span>
                                        </td>
                                        <td className="px-2 py-2 text-right tabular-nums">
                                            {p.mesas ?? '—'}
                                        </td>
                                        <td className="px-2 py-2 text-right tabular-nums">
                                            {p.testigos}
                                        </td>
                                        <td className="px-2 py-2 text-right tabular-nums">
                                            {p.cobertura === null
                                                ? '—'
                                                : `${p.cobertura} % (${p.cubiertas} de ${p.mesas})`}
                                        </td>
                                        <td className="px-2 py-2">
                                            {p.lista_sin_testigo ??
                                                'Defina el número de mesas del puesto'}
                                        </td>
                                        <td className="px-2 py-2">
                                            {p.repetidas}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <p className="text-sm text-suave">
                    Para calcular la cobertura, el administrador define cuántas
                    mesas tiene cada puesto en Listas → Puestos de votación →
                    Mesas.
                </p>
            </section>
        </>
    );
}

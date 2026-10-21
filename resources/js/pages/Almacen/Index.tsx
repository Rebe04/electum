import { Head, Link, usePage } from '@inertiajs/react';
import ChipInsumo from '@/components/almacen/chip-insumo';
import Kpi from '@/components/kpi';
import { Button } from '@/components/ui/button';
import { num } from '@/lib/formato';
import { mapa } from '@/routes/almacen';
import { create as devolucion } from '@/routes/almacen/devoluciones';
import { create as entrada } from '@/routes/almacen/entradas';
import { create as entrega } from '@/routes/almacen/entregas';
import { index as insumos } from '@/routes/almacen/insumos';
import { index as movimientos } from '@/routes/almacen/movimientos';
import type { CifrasAlmacen, FilaExistencia } from '@/types/almacen';

type Props = {
    insumos: FilaExistencia[];
    cifras: CifrasAlmacen;
};

// RF-ALM-02: existencias de la bodega (admin y almacenista). Solo cantidades, sin dinero.
export default function AlmacenIndex({ insumos: filas, cifras }: Props) {
    const { auth } = usePage().props;
    const admin = auth.can.administrar === true;
    // El candidato ve existencias, movimientos y el mapa, sin registrar nada (RN-23).
    const lectura = auth.can['solo-lectura'] === true;
    const verMapa = auth.can['ver-todo'] === true;

    return (
        <>
            <Head title="Almacén" />

            <div className="grid gap-4">
                <div className="grid gap-1">
                    <h1 className="font-semibold">Almacén</h1>
                    <p className="text-sm text-suave">
                        Insumos de la campaña en bodega. Solo cantidades, sin
                        dinero.
                    </p>
                </div>

                <nav
                    aria-label="Acciones del almacén"
                    className="flex flex-wrap gap-2"
                >
                    {!lectura && (
                        <>
                            <Button asChild>
                                <Link href={entrada.url()}>
                                    Registrar entrada
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={entrega.url()}>Entregar</Link>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={devolucion.url()}>
                                    Recibir devolución
                                </Link>
                            </Button>
                        </>
                    )}
                    <Button asChild variant="outline">
                        <Link href={movimientos.url()}>Movimientos</Link>
                    </Button>
                    {admin && (
                        <Button asChild variant="outline">
                            <Link href={insumos.url()}>Insumos</Link>
                        </Button>
                    )}
                    {verMapa && (
                        <Button asChild variant="outline">
                            <Link href={mapa.url()}>Mapa de entregas</Link>
                        </Button>
                    )}
                </nav>

                <section
                    aria-label="Cifras de la bodega"
                    className="grid grid-cols-3 gap-2 sm:gap-3"
                >
                    <Kpi valor={cifras.insumos} texto="Insumos" />
                    <Kpi valor={cifras.unidades} texto="Unidades en bodega" />
                    <Kpi
                        valor={cifras.por_agotarse}
                        texto="Por agotarse"
                        alerta={cifras.por_agotarse > 0}
                    />
                </section>

                {filas.length === 0 ? (
                    <div className="rounded-tarjeta bg-superficie p-4 text-sm shadow-tarjeta">
                        <p>Aún no hay insumos.</p>
                        <p className="text-suave">
                            {admin
                                ? 'Créelos en Insumos.'
                                : 'Pida al administrador que los cree.'}
                        </p>
                    </div>
                ) : (
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {filas.map((insumo) => (
                            <li
                                key={insumo.id}
                                className="grid gap-1 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <h2 className="font-semibold">
                                        {insumo.nombre}
                                    </h2>
                                    <ChipInsumo insumo={insumo} />
                                </div>
                                <p className="font-display text-2xl font-semibold tabular-nums">
                                    {num(insumo.existencia)}{' '}
                                    <span className="text-base font-normal text-suave">
                                        {insumo.unidad}
                                    </span>
                                </p>
                                <p className="text-sm text-suave">
                                    Entregadas: {num(insumo.entregadas)}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

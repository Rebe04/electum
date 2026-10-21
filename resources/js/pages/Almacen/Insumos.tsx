import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import ChipInsumo from '@/components/almacen/chip-insumo';
import ModalInsumo from '@/components/almacen/modal-insumo';
import { Button } from '@/components/ui/button';
import { num } from '@/lib/formato';
import { index as almacen } from '@/routes/almacen';
import type { FilaExistencia } from '@/types/almacen';

type Props = { insumos: FilaExistencia[] };

// RF-ALM-03: catálogo de insumos (admin). Un insumo no se borra: se desactiva.
export default function AlmacenInsumos({ insumos }: Props) {
    const [editando, setEditando] = useState<FilaExistencia | null | 'nuevo'>(
        null,
    );

    return (
        <>
            <Head title="Insumos" />

            <div className="grid gap-4">
                <Link
                    href={almacen.url()}
                    className="text-sm font-semibold text-primario"
                >
                    ‹ Almacén
                </Link>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-semibold">Insumos</h1>
                    <Button onClick={() => setEditando('nuevo')}>
                        + Nuevo insumo
                    </Button>
                </div>

                {insumos.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-4 text-sm shadow-tarjeta">
                        Aún no hay insumos.
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {insumos.map((insumo) => (
                            <li
                                key={insumo.id}
                                className="flex flex-wrap items-center justify-between gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                            >
                                <div className="grid gap-0.5">
                                    <div className="flex items-center gap-2">
                                        <h2 className="font-semibold">
                                            {insumo.nombre}
                                        </h2>
                                        <ChipInsumo insumo={insumo} />
                                    </div>
                                    <p className="text-sm text-suave">
                                        Existencia: {num(insumo.existencia)}{' '}
                                        {insumo.unidad} · Mínimo:{' '}
                                        {num(insumo.minimo_alerta)}
                                    </p>
                                </div>
                                <Button
                                    variant="outline"
                                    onClick={() => setEditando(insumo)}
                                    aria-label={`Editar ${insumo.nombre}`}
                                >
                                    Editar
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            {editando !== null && (
                <ModalInsumo
                    insumo={editando === 'nuevo' ? null : editando}
                    onCerrar={() => setEditando(null)}
                />
            )}
        </>
    );
}

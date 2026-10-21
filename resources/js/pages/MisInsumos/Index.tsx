import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Chip from '@/components/chip';
import Confirmar from '@/components/confirmar';
import Kpi from '@/components/kpi';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { confirmar } from '@/routes/insumos';
import type { Paginador } from '@/types';
import type { TipoMovimiento } from '@/types/almacen';

type Movimiento = {
    id: number;
    tipo: TipoMovimiento;
    fecha: string;
    lineas: { insumo: string; unidad: string; cantidad: number }[];
    registro: string | null;
    anulado: boolean;
    motivo_anulacion: string | null;
    confirmado_en: string | null;
};

type Props = {
    en_su_poder: { insumo: string; unidad: string; cantidad: number }[];
    movimientos: Paginador<Movimiento>;
};

// RF-ALM-09: lo que el almacén le entregó a este coordinador o líder; confirma cada entrega.
export default function MisInsumos({ en_su_poder, movimientos }: Props) {
    const [confirmando, setConfirmando] = useState<number | null>(null);

    return (
        <>
            <Head title="Mis insumos" />

            <div className="grid gap-4">
                <div className="grid gap-1">
                    <h1 className="font-semibold">Mis insumos</h1>
                    <p className="text-sm text-suave">
                        Lo que el almacén le ha entregado. Confirme cada entrega
                        cuando la tenga en sus manos.
                    </p>
                </div>

                {en_su_poder.length > 0 && (
                    <section aria-label="En su poder" className="grid gap-2">
                        <h2 className="text-sm font-semibold">En su poder</h2>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                            {en_su_poder.map((t) => (
                                <Kpi
                                    key={t.insumo}
                                    valor={t.cantidad}
                                    texto={`${t.insumo} (${t.unidad})`}
                                />
                            ))}
                        </div>
                    </section>
                )}

                <ul className="grid gap-2">
                    {movimientos.data.map((m) => (
                        <li
                            key={m.id}
                            className="grid gap-1 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="text-sm text-suave tabular-nums">
                                    {m.fecha}
                                </span>
                                <Chip
                                    variante={
                                        m.tipo === 'entrega' ? 'rol' : 'ok'
                                    }
                                >
                                    {m.tipo === 'entrega'
                                        ? 'Entrega'
                                        : 'Devolución'}
                                </Chip>
                                {m.anulado ? (
                                    <Chip variante="mal">Anulada</Chip>
                                ) : m.confirmado_en ? (
                                    <Chip variante="ok">
                                        Recibido el {m.confirmado_en}
                                    </Chip>
                                ) : (
                                    m.tipo === 'entrega' && (
                                        <Chip variante="dup">
                                            Por confirmar
                                        </Chip>
                                    )
                                )}
                            </div>
                            <p
                                className={cn(
                                    'font-semibold',
                                    m.anulado && 'line-through',
                                )}
                            >
                                {m.lineas
                                    .map(
                                        (l) => `${num(l.cantidad)} ${l.insumo}`,
                                    )
                                    .join(', ')}
                            </p>
                            {m.registro && (
                                <p className="text-sm text-suave">
                                    Registró: {m.registro}
                                </p>
                            )}
                            {m.anulado && m.motivo_anulacion && (
                                <p className="text-sm text-peligro">
                                    Motivo: {m.motivo_anulacion}
                                </p>
                            )}
                            {m.tipo === 'entrega' &&
                                !m.anulado &&
                                !m.confirmado_en && (
                                    <Button
                                        className="justify-self-start"
                                        onClick={() => setConfirmando(m.id)}
                                    >
                                        Confirmar que recibí
                                    </Button>
                                )}
                        </li>
                    ))}
                </ul>

                <Paginacion paginador={movimientos} />
            </div>

            <Confirmar
                abierto={confirmando !== null}
                titulo="Confirmar que recibió"
                mensaje="Confirme solo si ya tiene estos insumos en sus manos. No se puede deshacer."
                textoConfirmar="Confirmar"
                onCerrar={() => setConfirmando(null)}
                onConfirmar={() =>
                    new Promise<boolean>((resolve) => {
                        if (confirmando === null) {
                            resolve(false);

                            return;
                        }

                        router.post(
                            confirmar.url(confirmando),
                            {},
                            {
                                preserveScroll: true,
                                onFinish: () => {
                                    setConfirmando(null);
                                    resolve(true);
                                },
                            },
                        );
                    })
                }
            />
        </>
    );
}

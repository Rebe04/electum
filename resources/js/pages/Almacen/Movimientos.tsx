import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import AnularMovimiento from '@/components/almacen/anular-movimiento';
import VolverAlmacen from '@/components/almacen/volver-almacen';
import BotonDescarga from '@/components/boton-descarga';
import Campo from '@/components/campo';
import Chip from '@/components/chip';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';
import { excel, index } from '@/routes/almacen/movimientos';
import type { Paginador } from '@/types';
import type {
    FilaMovimiento,
    FiltrosMovimientos,
    TipoMovimiento,
} from '@/types/almacen';

type Props = {
    movimientos: Paginador<FilaMovimiento>;
    filtros: FiltrosMovimientos;
    insumos: { id: number; nombre: string }[];
};

const TIPOS: Record<TipoMovimiento, string> = {
    entrada: 'Entrada',
    entrega: 'Entrega',
    devolucion: 'Devolución',
};

/** Solo los filtros con valor, para la URL. */
function consulta(filtros: Record<string, string | number | null>) {
    return Object.fromEntries(
        Object.entries(filtros).filter(([, v]) => v !== null && v !== ''),
    );
}

// RF-ALM-07, RF-ALM-08: movimientos con filtros, anulación y Excel (admin y almacenista).
export default function AlmacenMovimientos({
    movimientos,
    filtros,
    insumos,
}: Props) {
    const [borrador, setBorrador] = useState({
        tipo: filtros.tipo ?? '',
        insumo: filtros.insumo === null ? '' : String(filtros.insumo),
        desde: filtros.desde ?? '',
        hasta: filtros.hasta ?? '',
        cedula: filtros.cedula ?? '',
    });
    const [anulando, setAnulando] = useState<number | null>(null);

    function filtrar(e: FormEvent) {
        e.preventDefault();
        router.get(index.url(), consulta(borrador), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    return (
        <>
            <Head title="Movimientos del almacén" />

            <div className="grid gap-4">
                <VolverAlmacen />
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h1 className="font-semibold">Movimientos</h1>
                    <BotonDescarga
                        href={excel.url({ query: consulta(filtros) })}
                    >
                        Descargar Excel
                    </BotonDescarga>
                </div>

                <form
                    onSubmit={filtrar}
                    aria-label="Filtros"
                    className="grid grid-cols-2 gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:grid-cols-3 sm:p-4 lg:grid-cols-6"
                >
                    <Campo id="filtro-tipo" etiqueta="Tipo">
                        {(control) => (
                            <NativeSelect
                                {...control}
                                value={borrador.tipo}
                                onChange={(e) =>
                                    setBorrador({
                                        ...borrador,
                                        tipo: e.target.value,
                                    })
                                }
                            >
                                <option value="">Todos</option>
                                {Object.entries(TIPOS).map(([valor, texto]) => (
                                    <option key={valor} value={valor}>
                                        {texto}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    <Campo id="filtro-insumo" etiqueta="Insumo">
                        {(control) => (
                            <NativeSelect
                                {...control}
                                value={borrador.insumo}
                                onChange={(e) =>
                                    setBorrador({
                                        ...borrador,
                                        insumo: e.target.value,
                                    })
                                }
                            >
                                <option value="">Todos los insumos</option>
                                {insumos.map((i) => (
                                    <option key={i.id} value={i.id}>
                                        {i.nombre}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    <Campo id="filtro-desde" etiqueta="Desde">
                        {(control) => (
                            <Input
                                {...control}
                                type="date"
                                value={borrador.desde}
                                onChange={(e) =>
                                    setBorrador({
                                        ...borrador,
                                        desde: e.target.value,
                                    })
                                }
                            />
                        )}
                    </Campo>
                    <Campo id="filtro-hasta" etiqueta="Hasta">
                        {(control) => (
                            <Input
                                {...control}
                                type="date"
                                value={borrador.hasta}
                                onChange={(e) =>
                                    setBorrador({
                                        ...borrador,
                                        hasta: e.target.value,
                                    })
                                }
                            />
                        )}
                    </Campo>
                    <Campo id="filtro-cedula" etiqueta="Cédula">
                        {(control) => (
                            <Input
                                {...control}
                                inputMode="numeric"
                                value={borrador.cedula}
                                onChange={(e) =>
                                    setBorrador({
                                        ...borrador,
                                        cedula: e.target.value,
                                    })
                                }
                            />
                        )}
                    </Campo>
                    <Button type="submit" className="self-end">
                        Filtrar
                    </Button>
                </form>

                {movimientos.data.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-4 text-sm shadow-tarjeta">
                        No hay movimientos con estos filtros.
                    </p>
                ) : (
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
                                        {TIPOS[m.tipo]}
                                    </Chip>
                                    {m.anulado && (
                                        <Chip variante="mal">Anulado</Chip>
                                    )}
                                    {m.confirmado_en && !m.anulado && (
                                        <Chip variante="ok">
                                            Recibido el {m.confirmado_en}
                                        </Chip>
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
                                            (l) =>
                                                `${num(l.cantidad)} ${l.insumo}`,
                                        )
                                        .join(', ')}
                                </p>
                                {m.persona && (
                                    <p className="text-sm">
                                        {m.persona.nombre} · C.C.{' '}
                                        {m.persona.cedula}
                                        {m.persona.tipo && (
                                            <span className="text-suave">
                                                {' '}
                                                · {m.persona.tipo}
                                            </span>
                                        )}
                                        {m.persona.telefono && (
                                            <span className="text-suave">
                                                {' '}
                                                · Tel. {m.persona.telefono}
                                            </span>
                                        )}
                                    </p>
                                )}
                                {m.lugar && (
                                    <p className="text-sm text-suave">
                                        {m.lugar}
                                    </p>
                                )}
                                {(m.acta || m.nota) && (
                                    <p className="text-sm text-suave">
                                        {[m.acta && `Acta ${m.acta}`, m.nota]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                )}
                                {m.registro && (
                                    <p className="text-sm text-suave">
                                        Registró: {m.registro}
                                    </p>
                                )}
                                {m.anulado && m.motivo_anulacion && (
                                    <p className="text-sm text-peligro">
                                        Motivo de la anulación:{' '}
                                        {m.motivo_anulacion}
                                    </p>
                                )}
                                {!m.anulado && (
                                    <Button
                                        variant="outline"
                                        className="justify-self-start"
                                        onClick={() => setAnulando(m.id)}
                                    >
                                        Anular
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                <Paginacion paginador={movimientos} />
            </div>

            {anulando !== null && (
                <AnularMovimiento
                    id={anulando}
                    onCerrar={() => setAnulando(null)}
                />
            )}
        </>
    );
}

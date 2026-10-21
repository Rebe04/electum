import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import DatosMovimiento from '@/components/almacen/datos-movimiento';
import LineasInsumo, {
    cantidadCon,
    lineaVacia,
    lineasParaEnviar,
} from '@/components/almacen/lineas-insumo';
import VolverAlmacen from '@/components/almacen/volver-almacen';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/almacen/entradas';
import type { InsumoActivo, LineaForm } from '@/types/almacen';

type Props = { insumos: InsumoActivo[]; hoy: string };

type FormEntrada = {
    fecha: string;
    acta: string;
    nota: string;
    lineas: LineaForm[];
};

// RF-ALM-04: lo que llega a la bodega.
export default function AlmacenEntrada({ insumos, hoy }: Props) {
    const form = useForm<FormEntrada>({
        fecha: hoy,
        acta: '',
        nota: '',
        lineas: [lineaVacia()],
    });

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.transform((d) => ({ ...d, lineas: lineasParaEnviar(d.lineas) }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title="Registrar entrada" />

            <form onSubmit={guardar} className="grid gap-4">
                <VolverAlmacen />
                <h1 className="font-semibold">Registrar entrada</h1>

                {insumos.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-4 text-sm shadow-tarjeta">
                        No hay insumos activos. El administrador los crea en
                        Insumos.
                    </p>
                ) : (
                    <div className="grid gap-4 rounded-tarjeta bg-superficie p-4 shadow-tarjeta">
                        <DatosMovimiento
                            valor={form.data}
                            hoy={hoy}
                            onCambiar={(c) =>
                                form.setData({ ...form.data, ...c })
                            }
                            errores={form.errors}
                        />
                        <LineasInsumo
                            lineas={form.data.lineas}
                            onCambiar={(lineas) =>
                                form.setData('lineas', lineas)
                            }
                            opciones={insumos.map((i) => ({
                                ...i,
                                disponible: i.existencia,
                            }))}
                            disponible={(o) =>
                                `en bodega ${cantidadCon(o.disponible, o.unidad)}`
                            }
                            errores={form.errors}
                        />
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Guardar entrada
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}

import { Head, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import BuscarCedula from '@/components/almacen/buscar-cedula';
import DatosMovimiento from '@/components/almacen/datos-movimiento';
import LineasInsumo, {
    cantidadCon,
    lineaVacia,
    lineasParaEnviar,
} from '@/components/almacen/lineas-insumo';
import TarjetaPersona from '@/components/almacen/tarjeta-persona';
import VolverAlmacen from '@/components/almacen/volver-almacen';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/almacen/devoluciones';
import type { LineaForm, PersonaBuscada } from '@/types/almacen';

type Props = { hoy: string; persona: PersonaBuscada | null };

type FormDevolucion = {
    fecha: string;
    acta: string;
    nota: string;
    lineas: LineaForm[];
};

// RF-ALM-06: recibir lo que devuelve quien recibió; nadie devuelve más de lo que tiene.
export default function AlmacenDevolucion({ hoy, persona }: Props) {
    const form = useForm<FormDevolucion>({
        fecha: hoy,
        acta: '',
        nota: '',
        lineas: [lineaVacia()],
    });
    const tenencias = persona?.tenencias ?? [];

    function guardar(e: FormEvent) {
        e.preventDefault();

        if (!persona) {
            return;
        }

        form.transform((d) => ({
            ...d,
            busqueda: persona.busqueda,
            cedula: persona.cedula,
            lineas: lineasParaEnviar(d.lineas),
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
        });
    }

    return (
        <>
            <Head title="Recibir devolución" />

            <div className="grid gap-4">
                <VolverAlmacen />
                <h1 className="font-semibold">Recibir devolución</h1>

                <section className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta">
                    <BuscarCedula
                        key={persona?.cedula ?? ''}
                        pantalla="devolucion"
                        inicial={persona?.cedula ?? ''}
                    />
                    {persona?.encontrada && (
                        <TarjetaPersona persona={persona} />
                    )}
                    {persona && tenencias.length === 0 && (
                        <p aria-live="polite" className="text-sm">
                            Esta persona no tiene insumos por devolver.
                        </p>
                    )}
                </section>

                {persona && tenencias.length > 0 && (
                    <form
                        onSubmit={guardar}
                        className="grid gap-4 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                    >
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
                            opciones={tenencias.map((t) => ({
                                id: t.insumo_id,
                                nombre: t.nombre,
                                unidad: t.unidad,
                                disponible: t.cantidad,
                            }))}
                            disponible={(o) =>
                                `tiene ${cantidadCon(o.disponible, o.unidad)}`
                            }
                            errores={form.errors}
                        />
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Guardar devolución
                        </Button>
                    </form>
                )}
            </div>
        </>
    );
}

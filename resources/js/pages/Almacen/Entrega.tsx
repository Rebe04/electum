import { Head, router, useForm } from '@inertiajs/react';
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
import Campo from '@/components/campo';
import SelectorBarrio from '@/components/referidos/selector-barrio';
import SelectorMunicipio from '@/components/selector-municipio';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { create, store } from '@/routes/almacen/entregas';
import type { InsumoActivo, LineaForm, PersonaBuscada } from '@/types/almacen';
import type { MunicipioOpcion } from '@/types/listas';
import type { BarrioOpcion } from '@/types/referidos';

type Props = {
    insumos: InsumoActivo[];
    hoy: string;
    persona: PersonaBuscada | null;
    barrios: BarrioOpcion[];
    municipio_predeterminado: number;
    municipios?: MunicipioOpcion[];
};

type FormEntrega = {
    fecha: string;
    acta: string;
    nota: string;
    lineas: LineaForm[];
    nombre: string;
    telefono: string;
    municipio_id: number | null;
    barrio_id: number | null;
    barrio_texto: string;
};

// RF-ALM-05, RF-ALM-06: entregar insumos a quien se encuentra por su cédula o a una persona externa.
export default function AlmacenEntrega({
    insumos,
    hoy,
    persona,
    barrios,
    municipios,
}: Props) {
    const form = useForm<FormEntrega>({
        fecha: hoy,
        acta: '',
        nota: '',
        lineas: [lineaVacia()],
        nombre: '',
        telefono: '',
        municipio_id: null,
        barrio_id: null,
        barrio_texto: '',
    });
    const externa = persona !== null && !persona.encontrada;

    function guardar(e: FormEvent) {
        e.preventDefault();

        if (!persona) {
            return;
        }

        form.transform((d) => ({
            ...d,
            cedula: persona.cedula,
            lineas: lineasParaEnviar(d.lineas),
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                router.reload({ only: ['insumos'] });
            },
        });
    }

    return (
        <>
            <Head title="Entregar insumos" />

            <div className="grid gap-4">
                <VolverAlmacen />
                <h1 className="font-semibold">Entregar insumos</h1>

                <section className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta">
                    <BuscarCedula
                        url={create.url()}
                        inicial={persona?.cedula ?? ''}
                    />
                    {persona?.encontrada && (
                        <TarjetaPersona persona={persona} />
                    )}
                    {externa && (
                        <p aria-live="polite" className="text-sm">
                            La cédula {persona.cedula} no está registrada.
                            Escriba los datos de la persona.
                        </p>
                    )}
                </section>

                {persona && (
                    <form
                        onSubmit={guardar}
                        className="grid gap-4 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
                    >
                        {externa && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <Campo
                                    id="externa-nombre"
                                    etiqueta="Nombre completo"
                                    error={form.errors.nombre}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            value={form.data.nombre}
                                            onChange={(e) =>
                                                form.setData(
                                                    'nombre',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            minLength={5}
                                            maxLength={120}
                                            autoComplete="off"
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="externa-telefono"
                                    etiqueta="Teléfono"
                                    error={form.errors.telefono}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="tel"
                                            inputMode="tel"
                                            value={form.data.telefono}
                                            onChange={(e) =>
                                                form.setData(
                                                    'telefono',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            autoComplete="off"
                                        />
                                    )}
                                </Campo>
                                <SelectorMunicipio
                                    id="externa-municipio"
                                    municipios={municipios ?? []}
                                    cargando={municipios === undefined}
                                    valor={form.data.municipio_id}
                                    etiqueta="Municipio (opcional)"
                                    error={form.errors.municipio_id}
                                    onCambiar={(municipio) =>
                                        form.setData({
                                            ...form.data,
                                            municipio_id: municipio,
                                            barrio_id: null,
                                            barrio_texto: '',
                                        })
                                    }
                                />
                                {form.data.municipio_id !== null && (
                                    <SelectorBarrio
                                        id="externa-barrio"
                                        barrios={barrios}
                                        municipioId={form.data.municipio_id}
                                        valor={{
                                            barrio_id: form.data.barrio_id,
                                            barrio_texto:
                                                form.data.barrio_texto,
                                        }}
                                        onCambiar={(c) =>
                                            form.setData({ ...form.data, ...c })
                                        }
                                        errores={form.errors}
                                    />
                                )}
                            </div>
                        )}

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
                                `quedan ${cantidadCon(o.disponible, o.unidad)}`
                            }
                            errores={form.errors}
                        />
                        <Button
                            type="submit"
                            className="justify-self-start"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Guardar entrega
                        </Button>
                    </form>
                )}
            </div>
        </>
    );
}

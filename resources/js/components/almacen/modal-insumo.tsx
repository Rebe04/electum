import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/almacen/insumos';
import type { FilaExistencia } from '@/types/almacen';

type Props = {
    /** Insumo que se edita; `null` para crear. */
    insumo: FilaExistencia | null;
    onCerrar: () => void;
};

/** Crear o editar un insumo (RF-ALM-03). La existencia no se escribe aquí. */
export default function ModalInsumo({ insumo, onCerrar }: Props) {
    const form = useForm({
        nombre: insumo?.nombre ?? '',
        unidad: insumo?.unidad ?? 'unidades',
        minimo_alerta: String(insumo?.minimo_alerta ?? 0),
        activo: insumo?.activo ?? true,
    });

    function guardar(e: FormEvent) {
        e.preventDefault();
        const opciones = { preserveScroll: true, onSuccess: onCerrar };

        if (insumo) {
            form.put(update.url(insumo.id), opciones);
        } else {
            form.post(store.url(), opciones);
        }
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={insumo ? 'Editar insumo' : 'Nuevo insumo'}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-insumo"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        {insumo ? 'Guardar cambios' : 'Crear'}
                    </Button>
                </>
            }
        >
            <form id="form-insumo" onSubmit={guardar} className="grid gap-3">
                <Campo
                    id="insumo-nombre"
                    etiqueta="Nombre"
                    error={form.errors.nombre}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.nombre}
                            onChange={(e) =>
                                form.setData('nombre', e.target.value)
                            }
                            placeholder="Ej.: Afiches"
                            required
                            maxLength={60}
                            autoFocus
                        />
                    )}
                </Campo>
                <Campo
                    id="insumo-unidad"
                    etiqueta="Unidad"
                    nota='Ej.: "unidades", "cajas", "rollos".'
                    error={form.errors.unidad}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.unidad}
                            onChange={(e) =>
                                form.setData('unidad', e.target.value)
                            }
                            maxLength={20}
                        />
                    )}
                </Campo>
                <Campo
                    id="insumo-minimo"
                    etiqueta="Mínimo de alerta"
                    nota='Cuando queden esta cantidad o menos, el insumo se marca "Quedan pocas".'
                    error={form.errors.minimo_alerta}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={100000}
                            value={form.data.minimo_alerta}
                            onChange={(e) =>
                                form.setData('minimo_alerta', e.target.value)
                            }
                            required
                        />
                    )}
                </Campo>
                {insumo && (
                    <div className="flex items-center gap-3">
                        <Checkbox
                            id="insumo-activo"
                            checked={form.data.activo}
                            onCheckedChange={(v) =>
                                form.setData('activo', v === true)
                            }
                        />
                        <Label htmlFor="insumo-activo">
                            Insumo activo (desmarque para que no se ofrezca en
                            entradas ni entregas)
                        </Label>
                    </div>
                )}
            </form>
        </Modal>
    );
}

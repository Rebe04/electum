import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    /** URL de `puestos.update` (PUT). */
    url: string;
    puesto: string;
    mesas: number | null;
    onCerrar: () => void;
};

/** Número de mesas de un puesto (RF-LIS-03): vacío o de 1 a 500. */
export default function ModalMesas({ url, puesto, mesas, onCerrar }: Props) {
    const form = useForm({ mesas: mesas === null ? '' : String(mesas) });

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.put(url, {
            preserveScroll: true,
            errorBag: 'editar',
            onSuccess: onCerrar,
        });
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={`Mesas de ${puesto}`}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-mesas"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar cambios
                    </Button>
                </>
            }
        >
            <form id="form-mesas" onSubmit={guardar} className="grid gap-3">
                <Campo
                    id="mesas-numero"
                    etiqueta="Número de mesas"
                    nota="Número total de mesas del puesto. Sirve para calcular la cobertura de testigos."
                    error={form.errors.mesas}
                    opcional
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={500}
                            value={form.data.mesas}
                            onChange={(e) =>
                                form.setData('mesas', e.target.value)
                            }
                            autoFocus
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

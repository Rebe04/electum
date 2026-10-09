import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    /** URL de `update` del elemento (PUT). */
    url: string;
    nombre: string;
    onCerrar: () => void;
};

/** Renombrar un elemento de una lista o un candidato (RF-LIS-03, RF-LIS-06). */
export default function ModalNombre({ url, nombre, onCerrar }: Props) {
    const form = useForm({ nombre });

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
            titulo="Renombrar"
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-renombrar"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar cambios
                    </Button>
                </>
            }
        >
            <form id="form-renombrar" onSubmit={guardar} className="grid gap-3">
                <Campo
                    id="renombrar-nombre"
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
                            required
                            maxLength={100}
                            autoFocus
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

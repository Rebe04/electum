import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { anular } from '@/routes/almacen/movimientos';

type Props = { id: number; onCerrar: () => void };

/** Anular un movimiento con su motivo (RF-ALM-07): no se borra ni se deshace. */
export default function AnularMovimiento({ id, onCerrar }: Props) {
    const form = useForm({ motivo: '' });

    function confirmar(e: FormEvent) {
        e.preventDefault();
        form.post(anular.url(id), {
            preserveScroll: true,
            onSuccess: onCerrar,
        });
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            rol="alertdialog"
            titulo="Anular movimiento"
            descripcion="Se devuelve la existencia y el movimiento queda tachado con su motivo. No se puede deshacer."
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-anular"
                        variant="destructive"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Anular
                    </Button>
                </>
            }
        >
            <form id="form-anular" onSubmit={confirmar} className="grid gap-3">
                <Campo
                    id="anular-motivo"
                    etiqueta="Motivo"
                    error={form.errors.motivo}
                >
                    {(control) => (
                        <Textarea
                            {...control}
                            value={form.data.motivo}
                            onChange={(e) =>
                                form.setData('motivo', e.target.value)
                            }
                            placeholder="Ej.: cantidad mal escrita, se registra de nuevo"
                            required
                            minLength={5}
                            maxLength={200}
                            rows={3}
                            autoFocus
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

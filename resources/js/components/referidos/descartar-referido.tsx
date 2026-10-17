import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { descartar } from '@/routes/referidos';
import type { FilaReferido } from '@/types/referidos';

/**
 * Descartar un registro (RF-REF-07): deja de contar en informes y se puede restaurar. El motivo
 * es opcional; sin motivo, el servidor usa "Descartado manualmente".
 */
export default function DescartarReferido({
    fila,
    onCerrar,
}: {
    fila: FilaReferido;
    onCerrar: () => void;
}) {
    const form = useForm({ motivo: '' });
    const id = `descartar-referido-${fila.id}`;
    const errores = form.errors as Record<string, string | undefined>;

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.post(descartar.url(fila.id), {
            preserveScroll: true,
            onSuccess: onCerrar,
        });
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Descartar registro"
            descripcion={`El registro de ${fila.nombre_completo} dejará de contar en informes. Podrá restaurarlo después.`}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form={id}
                        variant="destructive"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Descartar
                    </Button>
                </>
            }
        >
            <form id={id} onSubmit={guardar} className="grid gap-4">
                <Campo
                    id={`${id}-motivo`}
                    etiqueta="Motivo"
                    opcional
                    error={errores.motivo ?? errores.estado}
                >
                    {(control) => (
                        <Textarea
                            {...control}
                            value={form.data.motivo}
                            onChange={(e) =>
                                form.setData('motivo', e.target.value)
                            }
                            placeholder="Ej.: número equivocado, persona no existe…"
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

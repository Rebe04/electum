import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import CamposConsulta, {
    paraEditar,
    paraEnviar,
} from '@/components/consultas/campos-consulta';
import type { DatosConsulta } from '@/components/consultas/campos-consulta';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/consultas';
import type { PreguntaFormulario } from '@/types/consultas';

type Props = {
    plantilla: PreguntaFormulario[];
    onCerrar: () => void;
};

/** Modal "Nueva consulta" (RF-CON-03): al crearla, el servidor abre "Barrios y metas". */
export default function FormConsulta({ plantilla, onCerrar }: Props) {
    const form = useForm<DatosConsulta>({
        nombre: '',
        preguntas: paraEditar(plantilla),
        opcion_campana: '',
    });

    function crear(e: FormEvent) {
        e.preventDefault();
        form.transform(paraEnviar);
        form.post(store.url());
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Nueva consulta"
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-consulta"
                        className="bg-consulta text-white hover:bg-consulta/90"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Crear
                    </Button>
                </>
            }
        >
            <form id="form-consulta" onSubmit={crear} noValidate>
                <CamposConsulta
                    id="consulta-nueva"
                    datos={form.data}
                    errores={form.errors}
                    onCambiar={(cambios) =>
                        form.setData({ ...form.data, ...cambios })
                    }
                />
            </form>
        </Modal>
    );
}

import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import CamposConsulta, {
    paraEnviar,
} from '@/components/consultas/campos-consulta';
import type { DatosConsulta } from '@/components/consultas/campos-consulta';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/consultas';
import type { OpcionesIniciales } from '@/types/consultas';

type Props = {
    iniciales: OpcionesIniciales;
    onCerrar: () => void;
};

/** Modal "Nueva consulta" (RF-CON-03): al crearla, el servidor abre "Barrios y metas". */
export default function FormConsulta({ iniciales, onCerrar }: Props) {
    const form = useForm<DatosConsulta>({
        nombre: '',
        candidatos: iniciales.candidatos.join('\n'),
        problemas: iniciales.problemas.join('\n'),
        candidato_propio: '',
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
                    onCambiar={(campo, valor) => form.setData(campo, valor)}
                />
            </form>
        </Modal>
    );
}

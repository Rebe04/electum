import { useState } from 'react';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    abierto: boolean;
    onCerrar: () => void;
    titulo: string;
    mensaje: string;
    textoConfirmar?: string;
    peligro?: boolean;
    /**
     * Si devuelve `false` (o una promesa que resuelve en `false`) o la promesa se rechaza, el
     * modal queda abierto. Para que se vea "ocupado" durante una visita de Inertia, devuelva una
     * promesa que resuelva al terminar (p. ej. con `onFinish` o `onSuccess` de la visita).
     */
    onConfirmar: () => unknown;
};

export default function Confirmar({
    abierto,
    onCerrar,
    titulo,
    mensaje,
    textoConfirmar = 'Confirmar',
    peligro = false,
    onConfirmar,
}: Props) {
    const [ocupado, setOcupado] = useState(false);

    // Mientras la acción corre no se cierra (Escape, velo o Cancelar): su resultado decide.
    const cerrar = () => {
        if (!ocupado) {
            onCerrar();
        }
    };

    async function confirmar() {
        setOcupado(true);
        let cerrarAlTerminar = false;

        try {
            cerrarAlTerminar = (await onConfirmar()) !== false;
        } catch (error) {
            // El modal queda abierto; el error se reporta sin quedar como promesa sin capturar.
            console.error(error);
        } finally {
            setOcupado(false);
        }

        if (cerrarAlTerminar) {
            onCerrar();
        }
    }

    return (
        <Modal
            abierto={abierto}
            onCerrar={cerrar}
            titulo={titulo}
            descripcion={mensaje}
            rol="alertdialog"
            acciones={
                <>
                    <Button
                        variant="outline"
                        onClick={cerrar}
                        disabled={ocupado}
                    >
                        Cancelar
                    </Button>
                    <Button
                        variant={peligro ? 'destructive' : 'default'}
                        onClick={() => void confirmar()}
                        disabled={ocupado}
                    >
                        {ocupado && <Spinner />}
                        {textoConfirmar}
                    </Button>
                </>
            }
        />
    );
}

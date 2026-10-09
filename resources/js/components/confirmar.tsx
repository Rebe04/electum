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
    /** Si devuelve `false` (o una promesa que resuelve en `false`), el modal queda abierto. */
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

    async function confirmar() {
        setOcupado(true);

        try {
            if ((await onConfirmar()) !== false) {
                onCerrar();
            }
        } finally {
            setOcupado(false);
        }
    }

    return (
        <Modal
            abierto={abierto}
            onCerrar={onCerrar}
            titulo={titulo}
            descripcion={mensaje}
            rol="alertdialog"
            acciones={
                <>
                    <Button
                        variant="outline"
                        onClick={onCerrar}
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

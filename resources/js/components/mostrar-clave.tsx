import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { TEXTOS } from '@/lib/textos';
import type { Credenciales } from '@/types';

type Props = { credenciales: Credenciales | null; onCerrar: () => void };

const caja =
    'rounded-control bg-neutro-fondo p-3 font-mono text-[1.3rem] select-all';

/** Usuario y contraseña temporal, una sola vez (RF-AUT-07, doc 06 §4). */
export default function MostrarClave({ credenciales, onCerrar }: Props) {
    if (!credenciales) {
        return null;
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={credenciales.titulo}
            descripcion={TEXTOS.entregarCredenciales}
            acciones={<Button onClick={onCerrar}>Listo</Button>}
        >
            <dl className="grid gap-3">
                <div>
                    <dt className="text-sm text-suave">Usuario</dt>
                    <dd className={caja}>{credenciales.usuario}</dd>
                </div>
                <div>
                    <dt className="text-sm text-suave">Contraseña</dt>
                    <dd className={caja}>{credenciales.clave}</dd>
                </div>
            </dl>
            <p className="mt-3 text-sm font-semibold text-alerta">
                {TEXTOS.claveUnaVez}
            </p>
        </Modal>
    );
}

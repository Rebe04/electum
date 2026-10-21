import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { buscar } from '@/routes/almacen/persona';

type Props = {
    /** Pantalla que busca: el servidor vuelve a ella. */
    pantalla: 'entrega' | 'devolucion';
    /** Cédula de la persona buscada (la que guarda el servidor), para mostrarla en el campo. */
    inicial?: string;
};

/**
 * Busca a la persona por su cédula exacta (RF-ALM-05). La búsqueda queda en la auditoría y el
 * servidor la recuerda en esta pantalla hasta guardar el movimiento: no es un buscador por nombre.
 */
export default function BuscarCedula({ pantalla, inicial = '' }: Props) {
    const { errors } = usePage().props;
    const [cedula, setCedula] = useState(inicial);
    const [buscando, setBuscando] = useState(false);

    function enviar(e: FormEvent) {
        e.preventDefault();
        router.post(
            buscar.url(),
            { cedula, pantalla },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setBuscando(true),
                onFinish: () => setBuscando(false),
            },
        );
    }

    return (
        <form onSubmit={enviar} className="grid gap-2" role="search">
            <Campo
                id="buscar-cedula"
                etiqueta="Cédula de quien recibe o devuelve"
                error={errors.cedula}
            >
                {(control) => (
                    <div className="flex gap-2">
                        <Input
                            {...control}
                            inputMode="numeric"
                            autoComplete="off"
                            value={cedula}
                            onChange={(e) => setCedula(e.target.value)}
                            required
                            maxLength={20}
                        />
                        <Button type="submit" disabled={buscando}>
                            {buscando && <Spinner />}
                            Buscar
                        </Button>
                    </div>
                )}
            </Campo>
        </form>
    );
}

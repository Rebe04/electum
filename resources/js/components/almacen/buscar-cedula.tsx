import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    /** URL de la página (entrega o devolución); la búsqueda va en `?cedula=`. */
    url: string;
    inicial?: string;
};

/**
 * Busca a la persona por su cédula exacta (RF-ALM-05) con una recarga parcial de `persona`. Cada
 * búsqueda queda en la auditoría: no es un buscador por nombre.
 */
export default function BuscarCedula({ url, inicial = '' }: Props) {
    const { errors } = usePage().props;
    const [cedula, setCedula] = useState(inicial);
    const [buscando, setBuscando] = useState(false);

    function buscar(e: FormEvent) {
        e.preventDefault();
        router.get(
            url,
            { cedula },
            {
                only: ['persona', 'errors'],
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setBuscando(true),
                onFinish: () => setBuscando(false),
            },
        );
    }

    return (
        <form onSubmit={buscar} className="grid gap-2" role="search">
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

import { Head } from '@inertiajs/react';
import type { MisMesas } from '@/types/dia-e';

export default function MesasIndex({ testigo }: MisMesas) {
    return (
        <>
            <Head title="Mis mesas" />
            <h1 className="font-titulo text-xl font-semibold">{testigo.puesto}</h1>
        </>
    );
}

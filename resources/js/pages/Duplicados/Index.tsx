import { Head } from '@inertiajs/react';

// RF-DUP-01 · doc 06 §5.5. La tarjeta de cada cruce llega en la tarea de la página.
export default function DuplicadosIndex() {
    return (
        <>
            <Head title="Cruces de duplicados" />
            <h1 className="text-xl font-semibold">Cruces de duplicados</h1>
        </>
    );
}

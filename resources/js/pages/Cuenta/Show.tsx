import { Head, usePage } from '@inertiajs/react';

// RF-CTA-01 · doc 06 §5.12 (la Tarea 7 agrega cerrar sesión y el cambio de contraseña).
export default function CuentaShow() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Mi cuenta" />
            <h1 className="text-xl font-semibold">{auth.user?.nombre}</h1>
        </>
    );
}

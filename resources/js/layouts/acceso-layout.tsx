import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = { children: ReactNode; titulo?: string };

/** Login, cambio obligatorio de contraseña y página de error (doc 06 §3). */
export default function AccesoLayout({ children, titulo }: Props) {
    const { app } = usePage().props;

    return (
        <div className="flex min-h-svh items-center justify-center bg-linear-160 from-primario to-primario-oscuro px-4 py-8">
            <main className="w-full max-w-[380px] rounded-tarjeta bg-superficie p-6 text-card-foreground shadow-tarjeta">
                <div className="mb-6 flex items-center gap-3">
                    <img src="/icono.svg" alt="" className="size-9" />
                    <h1 className="text-lg font-semibold">
                        {titulo ?? app.nombre}
                    </h1>
                </div>
                {children}
            </main>
        </div>
    );
}

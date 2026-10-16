import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = { children: ReactNode; titulo?: string };

/** Login, cambio obligatorio de contraseña y página de error (doc 06 §3). */
export default function AccesoLayout({ children, titulo }: Props) {
    const { app } = usePage().props;

    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-noche bg-[radial-gradient(120%_70%_at_50%_0%,rgb(59_63_224/0.35),transparent_70%)] px-4 py-8">
            <div className="flex items-center gap-2.5">
                <img src="/marca.svg" alt="" className="h-9 w-auto" />
                <span className="font-display text-sm font-semibold tracking-[0.14em] text-white">
                    ELECTUM DATA
                </span>
            </div>
            <main className="w-full max-w-[380px] rounded-hoja bg-superficie p-6 text-card-foreground shadow-[0_20px_50px_rgb(0_0_0/0.35)]">
                <h1 className="mb-5 text-xl">{titulo ?? app.nombre}</h1>
                {children}
            </main>
        </div>
    );
}

import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';

type Props = { children: ReactNode; titulo?: string };

/** Login y cambio obligatorio de contraseña (doc 06 §3, app.js:188). */
export default function AccesoLayout({ children, titulo }: Props) {
    const { app } = usePage().props;

    return (
        <div className="flex min-h-svh items-center justify-center bg-linear-160 from-[#16324f] to-[#0e2238] px-4 py-8">
            <main className="w-full max-w-[380px] rounded-2xl bg-card p-6 text-card-foreground shadow-xl">
                <div className="mb-6 flex items-center gap-3">
                    <img src="/icono.svg" alt="" className="size-9" />
                    <span className="text-lg font-semibold">
                        {titulo ?? app.nombre}
                    </span>
                </div>
                {children}
            </main>
        </div>
    );
}

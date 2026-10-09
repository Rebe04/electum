import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import MenuPildoras from '@/components/menu-pildoras';
import MostrarClave from '@/components/mostrar-clave';
import type { Credenciales } from '@/types';

/** Marco de las pantallas con menú (doc 06 §3, RF-SIS-07). Persistente entre visitas. */
export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage();
    const { app, auth, menu } = props;
    const usuario = auth.user;
    const [credenciales, setCredenciales] = useState<Credenciales | null>(null);

    // RF-AUT-07: el flash de la visita abre las credenciales; se ven una sola vez.
    // RF-SIS-06: al cambiar de pantalla se cierran (Inertia avisa `navigate` antes que `flash`,
    // así que las credenciales que trae la visita nueva no se pierden).
    useEffect(() => {
        const dejarFlash = router.on('flash', (event) => {
            const nuevas = event.detail.flash.credenciales;

            if (nuevas) {
                setCredenciales(nuevas);
            }
        });
        const dejarNavegacion = router.on('navigate', () =>
            setCredenciales(null),
        );

        return () => {
            dejarFlash();
            dejarNavegacion();
        };
    }, []);

    return (
        <div className="min-h-svh bg-fondo">
            <header className="sticky top-0 z-40 bg-primario pt-[env(safe-area-inset-top)] text-white shadow-tarjeta">
                <div className="mx-auto flex max-w-[1180px] items-center gap-3 py-2.5 pr-[max(1rem,env(safe-area-inset-right))] pl-[max(1rem,env(safe-area-inset-left))]">
                    <img src="/icono.svg" alt="" className="size-7 shrink-0" />
                    <p className="min-w-0 flex-1 truncate font-semibold">
                        {app.nombre}
                    </p>
                    {usuario && (
                        <div className="max-w-[55%] min-w-0 text-right text-sm leading-tight">
                            <p className="truncate font-semibold">
                                {usuario.codigo} · {usuario.nombre}
                            </p>
                            <p className="truncate text-white/80">
                                {usuario.rol_etiqueta}
                            </p>
                        </div>
                    )}
                </div>
                <MenuPildoras entradas={menu} url={url} />
            </header>
            <main className="mx-auto max-w-[1180px] p-4 pr-[max(1rem,env(safe-area-inset-right))] pb-[max(1rem,env(safe-area-inset-bottom))] pl-[max(1rem,env(safe-area-inset-left))]">
                {children}
            </main>
            <MostrarClave
                credenciales={credenciales}
                onCerrar={() => setCredenciales(null)}
            />
        </div>
    );
}

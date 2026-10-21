import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import ColaEnSegundoPlano from '@/components/cola-en-segundo-plano';
import MenuInferior from '@/components/menu-inferior';
import MenuLateral from '@/components/menu-lateral';
import MostrarClave from '@/components/mostrar-clave';
import { cn } from '@/lib/utils';
import type { Credenciales } from '@/types';

/**
 * Marco de las pantallas con menú (doc 06 §3, RF-SIS-07). Persistente entre visitas. En el
 * celular: barra superior en azul noche y menú abajo; desde 1024 px, menú lateral.
 */
export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, url } = usePage();
    const { app, auth, menu } = props;
    // El panel de quienes supervisan aprovecha pantallas anchas (doc 06 §2).
    const panelAncho =
        auth.can.supervisar === true || auth.can['ver-todo'] === true;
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
        <div className="min-h-svh bg-fondo lg:pl-[232px] print:pl-0">
            <MenuLateral
                entradas={menu}
                url={url}
                campana={app.nombre}
                usuario={usuario}
            />
            <header className="sticky top-0 z-30 bg-noche pt-[env(safe-area-inset-top)] text-white lg:hidden print:hidden">
                <div className="mx-auto flex max-w-[1180px] items-center gap-3 py-2.5 pr-[max(1rem,env(safe-area-inset-right))] pl-[max(1rem,env(safe-area-inset-left))]">
                    <img
                        src="/marca.svg"
                        alt=""
                        className="h-7 w-auto shrink-0"
                    />
                    <p className="min-w-0 flex-1 truncate font-display font-semibold">
                        {app.nombre}
                    </p>
                    {usuario && (
                        <div className="max-w-[55%] min-w-0 text-right text-sm leading-tight">
                            <p className="truncate font-semibold">
                                {usuario.codigo} · {usuario.nombre}
                            </p>
                            <p className="truncate text-sobre-noche">
                                {usuario.rol_etiqueta}
                            </p>
                        </div>
                    )}
                </div>
            </header>
            <main
                className={cn(
                    'mx-auto max-w-[1180px] p-4 pr-[max(1rem,env(safe-area-inset-right))] pb-[calc(env(safe-area-inset-bottom)+5.5rem)] pl-[max(1rem,env(safe-area-inset-left))] lg:p-8',
                    panelAncho && 'lg:max-w-[1440px]',
                )}
            >
                {children}
            </main>
            <MenuInferior entradas={menu} url={url} />
            <MostrarClave
                credenciales={credenciales}
                onCerrar={() => setCredenciales(null)}
            />
            <ColaEnSegundoPlano />
        </div>
    );
}

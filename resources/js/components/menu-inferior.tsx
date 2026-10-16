import { Link } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { useState } from 'react';
import IconoMenu from '@/components/icono-menu';
import Modal from '@/components/modal';
import { agruparMenu, esActual, repartirBarraInferior } from '@/lib/navegacion';
import { cn } from '@/lib/utils';
import type { EntradaMenu } from '@/types';

type Props = { entradas: EntradaMenu[]; url: string };

const pestana =
    'flex min-h-14 w-full flex-col items-center justify-center gap-0.5 px-1 text-[0.72rem] leading-tight outline-none focus-visible:ring-[3px] focus-visible:ring-primario/40';

function Pildora({
    activa,
    children,
}: {
    activa: boolean;
    children: React.ReactNode;
}) {
    return (
        <span
            className={cn(
                'grid h-7 w-14 place-items-center rounded-full',
                activa && 'bg-info-fondo',
            )}
        >
            {children}
        </span>
    );
}

/**
 * Barra inferior del celular, por debajo de 1024 px (doc 06 §3): hasta cuatro destinos al
 * alcance del pulgar; si el rol tiene más, las tres primeras y "Menú" con todas agrupadas.
 */
export default function MenuInferior({ entradas, url }: Props) {
    const [abierto, setAbierto] = useState(false);

    if (entradas.length === 0) {
        return null;
    }

    const { fijas, resto } = repartirBarraInferior(entradas);
    const restoActivo = resto.some((e) => esActual(e.href, url));
    const { grupos, sueltas } = agruparMenu(entradas);

    return (
        <nav
            aria-label="Menú principal"
            className="fixed inset-x-0 bottom-0 z-40 border-t border-borde bg-superficie pr-[env(safe-area-inset-right)] pb-[env(safe-area-inset-bottom)] pl-[env(safe-area-inset-left)] lg:hidden print:hidden"
        >
            <ul className="mx-auto flex max-w-[640px]">
                {fijas.map((entrada) => {
                    const activa = esActual(entrada.href, url);

                    return (
                        <li key={entrada.id} className="min-w-0 flex-1">
                            <Link
                                href={entrada.href}
                                aria-current={activa ? 'page' : undefined}
                                className={cn(
                                    pestana,
                                    activa
                                        ? 'font-bold text-primario'
                                        : 'text-suave',
                                )}
                            >
                                <Pildora activa={activa}>
                                    <IconoMenu
                                        id={entrada.id}
                                        className="size-5"
                                    />
                                </Pildora>
                                <span className="max-w-full truncate">
                                    {entrada.titulo}
                                </span>
                            </Link>
                        </li>
                    );
                })}
                {resto.length > 0 && (
                    <li className="min-w-0 flex-1">
                        <button
                            type="button"
                            onClick={() => setAbierto(true)}
                            aria-haspopup="dialog"
                            className={cn(
                                pestana,
                                restoActivo
                                    ? 'font-bold text-primario'
                                    : 'text-suave',
                            )}
                        >
                            <Pildora activa={restoActivo}>
                                <Menu aria-hidden="true" className="size-5" />
                            </Pildora>
                            Menú
                        </button>
                    </li>
                )}
            </ul>
            {resto.length > 0 && (
                <Modal
                    abierto={abierto}
                    onCerrar={() => setAbierto(false)}
                    titulo="Menú"
                >
                    <div className="grid gap-4">
                        {[
                            ...grupos,
                            { id: 'sueltas', titulo: null, entradas: sueltas },
                        ]
                            .filter((grupo) => grupo.entradas.length > 0)
                            .map((grupo) => (
                                <div key={grupo.id} className="grid gap-1">
                                    {grupo.titulo && (
                                        <p className="text-xs font-semibold tracking-widest text-suave uppercase">
                                            {grupo.titulo}
                                        </p>
                                    )}
                                    <ul className="grid gap-1">
                                        {grupo.entradas.map((entrada) => {
                                            const activa = esActual(
                                                entrada.href,
                                                url,
                                            );

                                            return (
                                                <li key={entrada.id}>
                                                    <Link
                                                        href={entrada.href}
                                                        aria-current={
                                                            activa
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                        onClick={() =>
                                                            setAbierto(false)
                                                        }
                                                        className={cn(
                                                            'flex min-h-12 items-center gap-3 rounded-control px-3 font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-primario/40',
                                                            activa
                                                                ? 'bg-info-fondo text-info'
                                                                : 'text-texto hover:bg-neutro-fondo',
                                                        )}
                                                    >
                                                        <IconoMenu
                                                            id={entrada.id}
                                                            className="size-5 shrink-0"
                                                        />
                                                        {entrada.titulo}
                                                    </Link>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                            ))}
                    </div>
                </Modal>
            )}
        </nav>
    );
}

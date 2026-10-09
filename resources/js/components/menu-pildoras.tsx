import { Link } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { esActual } from '@/lib/navegacion';
import { cn } from '@/lib/utils';
import type { EntradaMenu } from '@/types';

type Props = { entradas: EntradaMenu[]; url: string };

/** Menú principal (doc 06 §2): píldoras con desplazamiento horizontal; la actual, centrada. */
export default function MenuPildoras({ entradas, url }: Props) {
    const actual = useRef<HTMLAnchorElement>(null);

    useEffect(() => {
        actual.current?.scrollIntoView({ inline: 'center', block: 'nearest' });
    }, [url]);

    if (entradas.length === 0) {
        return null;
    }

    return (
        <nav aria-label="Menú principal">
            <ul className="mx-auto sin-barra flex max-w-[1180px] gap-2 overflow-x-auto pt-1 pr-[max(1rem,env(safe-area-inset-right))] pb-2.5 pl-[max(1rem,env(safe-area-inset-left))]">
                {entradas.map((entrada) => {
                    const activa = esActual(entrada.href, url);

                    return (
                        <li key={entrada.id} className="shrink-0">
                            <Link
                                ref={activa ? actual : undefined}
                                href={entrada.href}
                                aria-current={activa ? 'page' : undefined}
                                className={cn(
                                    'inline-flex min-h-11 items-center rounded-full px-4 text-sm font-semibold whitespace-nowrap outline-none focus-visible:ring-[3px] focus-visible:ring-acento/60',
                                    activa
                                        ? 'bg-acento text-texto'
                                        : 'bg-white/10 text-white hover:bg-white/20',
                                )}
                            >
                                {entrada.titulo}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

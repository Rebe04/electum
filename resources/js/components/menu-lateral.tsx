import { Link } from '@inertiajs/react';
import IconoMenu from '@/components/icono-menu';
import { agruparMenu, esActual } from '@/lib/navegacion';
import { cn } from '@/lib/utils';
import type { EntradaMenu, Usuario } from '@/types';

type Props = {
    entradas: EntradaMenu[];
    url: string;
    campana: string;
    usuario: Usuario | null;
};

const enlace =
    'flex min-h-10 items-center gap-3 rounded-lg px-3 text-[0.9375rem] outline-none focus-visible:ring-[3px] focus-visible:ring-cian/60';

/**
 * Menú lateral en azul noche desde 1024 px (doc 06 §3): marca, campaña, pantallas agrupadas y,
 * abajo, el usuario con "Mi cuenta" (RF-SIS-07).
 */
export default function MenuLateral({
    entradas,
    url,
    campana,
    usuario,
}: Props) {
    const { grupos, sueltas } = agruparMenu(entradas);

    const item = (entrada: EntradaMenu) => {
        const activa = esActual(entrada.href, url);

        return (
            <li key={entrada.id}>
                <Link
                    href={entrada.href}
                    aria-current={activa ? 'page' : undefined}
                    className={cn(
                        enlace,
                        activa
                            ? 'bg-primario font-semibold text-white'
                            : 'text-menu hover:bg-noche-2 hover:text-white',
                    )}
                >
                    <IconoMenu
                        id={entrada.id}
                        className="size-[18px] shrink-0"
                    />
                    {entrada.titulo}
                </Link>
            </li>
        );
    };

    return (
        <aside className="fixed inset-y-0 left-0 z-40 hidden w-[232px] flex-col gap-5 overflow-y-auto bg-noche px-3 py-5 text-menu lg:flex print:hidden">
            <div className="flex items-center gap-2.5 px-2">
                <img src="/marca.svg" alt="" className="h-8 w-auto" />
                <span className="font-display text-[0.8rem] font-semibold tracking-[0.14em] text-white">
                    ELECTUM DATA
                </span>
            </div>
            <p className="rounded-control bg-noche-2 px-3 py-2.5 font-display text-sm font-medium break-words text-white">
                {campana}
            </p>
            <nav aria-label="Menú principal" className="grid gap-4">
                {grupos.map((grupo) => (
                    <div key={grupo.id} className="grid gap-1">
                        {grupo.titulo && (
                            <p className="px-3 pb-1 text-[0.7rem] font-semibold tracking-widest text-menu-grupo uppercase">
                                {grupo.titulo}
                            </p>
                        )}
                        <ul className="grid gap-0.5">
                            {grupo.entradas.map(item)}
                        </ul>
                    </div>
                ))}
                {sueltas.length > 0 && (
                    <ul
                        className={cn(
                            'grid gap-0.5',
                            grupos.length > 0 &&
                                'border-t border-white/10 pt-3',
                        )}
                    >
                        {sueltas.map(item)}
                    </ul>
                )}
            </nav>
            {usuario && (
                <div className="mt-auto rounded-control bg-noche-2 px-3 py-2.5 text-sm leading-tight">
                    <p className="truncate font-semibold text-white">
                        {usuario.codigo} · {usuario.nombre}
                    </p>
                    <p className="truncate text-sobre-noche">
                        {usuario.rol_etiqueta}
                    </p>
                </div>
            )}
        </aside>
    );
}

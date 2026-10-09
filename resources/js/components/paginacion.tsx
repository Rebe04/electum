import { Link } from '@inertiajs/react';
import { num } from '@/lib/formato';
import type { Paginador } from '@/types';

const enlace =
    'inline-flex min-h-11 items-center rounded-control px-3 font-semibold text-primario-2 hover:bg-neutro-fondo';

/** "‹ Anterior · {desde}–{hasta} de {total} · Siguiente ›" (doc 06 §4). */
export default function Paginacion({
    paginador,
}: {
    paginador: Paginador<unknown>;
}) {
    const {
        from,
        to,
        total,
        prev_page_url: anterior,
        next_page_url: siguiente,
    } = paginador;

    if (total === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Paginación"
            className="flex flex-wrap items-center justify-center gap-2 py-3 text-sm"
        >
            {anterior && (
                <Link href={anterior} className={enlace}>
                    ‹ Anterior
                </Link>
            )}
            <span className="text-suave tabular-nums">
                {num(from ?? 0)}–{num(to ?? 0)} de {num(total)}
            </span>
            {siguiente && (
                <Link href={siguiente} className={enlace}>
                    Siguiente ›
                </Link>
            )}
        </nav>
    );
}

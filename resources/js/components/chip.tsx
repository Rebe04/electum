import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const VARIANTES = {
    dup: 'bg-alerta-fondo text-alerta',
    sinmesa: 'bg-neutro-fondo text-suave',
    ok: 'bg-ok-fondo text-ok',
    mal: 'bg-peligro-fondo text-peligro',
    rol: 'bg-info-fondo text-info',
} as const;

type Props = {
    variante: keyof typeof VARIANTES;
    children: ReactNode;
    /** Ayuda al pasar el puntero (`title`). */
    titulo?: string;
};

/** Etiqueta corta de estado (doc 06 §4): texto oscuro sobre fondo claro (contraste AA). */
export default function Chip({ variante, children, titulo }: Props) {
    return (
        <span
            title={titulo}
            className={cn(
                'inline-flex items-center rounded-full px-2 py-0.5 text-[0.72rem] font-semibold uppercase',
                VARIANTES[variante],
            )}
        >
            {children}
        </span>
    );
}

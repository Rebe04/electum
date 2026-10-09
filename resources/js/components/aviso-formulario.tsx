import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { tipo: 'error' | 'info'; children: ReactNode };

/** Mensaje dentro de un formulario (".mensaje error|info" del legado). */
export default function AvisoFormulario({ tipo, children }: Props) {
    return (
        <div
            role={tipo === 'error' ? 'alert' : 'status'}
            className={cn(
                'rounded-md border px-3 py-2.5 text-sm',
                tipo === 'error'
                    ? 'border-red-200 bg-red-50 text-red-800'
                    : 'border-sky-200 bg-sky-50 text-sky-900',
            )}
        >
            {children}
        </div>
    );
}

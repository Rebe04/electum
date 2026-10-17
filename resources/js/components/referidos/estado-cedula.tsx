import { cn } from '@/lib/utils';
import type { EstadoCedula as Estado } from '@/types/referidos';

const AVISOS: Record<Estado, { texto: string; clase: string }> = {
    nuevo: { texto: '✓ Cédula nueva', clase: 'text-ok' },
    duplicado: {
        texto: '⚠ Esta persona ya fue registrada por otro líder. Puede continuar, pero quedará marcada como duplicada.',
        clase: 'text-alerta',
    },
    propio: {
        texto: '✕ Usted ya tiene registrada esta cédula.',
        clase: 'text-peligro',
    },
};

/**
 * Resultado de la verificación en vivo (RF-REF-04). La región está siempre montada para que el
 * lector de pantalla anuncie cada cambio (`aria-live`).
 */
export default function EstadoCedula({
    id,
    estado,
}: {
    id: string;
    estado: Estado | null;
}) {
    const aviso = estado ? AVISOS[estado] : null;

    return (
        <p
            id={id}
            aria-live="polite"
            className={cn('text-sm font-medium', aviso?.clase)}
        >
            {aviso?.texto}
        </p>
    );
}

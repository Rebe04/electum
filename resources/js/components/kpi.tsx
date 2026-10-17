import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';

type Props = {
    valor: number;
    texto: string;
    alerta?: boolean;
    /** Muestra "valor / de" (p. ej. líderes con registros de todos). */
    de?: number;
};

/** Cifra grande en Lexend + texto (doc 06 §4); la variante alerta usa el ámbar oscuro (AA). */
export default function Kpi({ valor, texto, alerta = false, de }: Props) {
    return (
        <div className="rounded-tarjeta border border-borde bg-superficie p-3 lg:p-4">
            <p
                className={cn(
                    'font-display text-[1.75rem] leading-tight font-semibold tabular-nums lg:text-[2rem]',
                    alerta ? 'text-alerta' : 'text-texto',
                )}
            >
                {de === undefined ? num(valor) : `${num(valor)} / ${num(de)}`}
            </p>
            <p className="text-sm text-suave">{texto}</p>
        </div>
    );
}

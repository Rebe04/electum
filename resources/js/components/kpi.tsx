import { num } from '@/lib/formato';
import { cn } from '@/lib/utils';

type Props = { valor: number; texto: string; alerta?: boolean };

/** Cifra grande + texto (doc 06 §4); la variante alerta usa el ámbar oscuro (contraste AA). */
export default function Kpi({ valor, texto, alerta = false }: Props) {
    return (
        <div className="rounded-tarjeta bg-superficie p-3 shadow-tarjeta">
            <p
                className={cn(
                    'text-2xl font-bold tabular-nums',
                    alerta ? 'text-alerta' : 'text-primario',
                )}
            >
                {num(valor)}
            </p>
            <p className="text-sm text-suave">{texto}</p>
        </div>
    );
}

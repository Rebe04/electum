import { cn } from '@/lib/utils';
import type { EventoAgenda, TipoEvento } from '@/types/agenda';
import { TIPOS } from '@/types/agenda';
import Chip from '@/components/chip';

/** Color por tipo (RF-AGE-02): texto oscuro sobre fondo claro (contraste AA). */
export const COLOR_TIPO: Record<TipoEvento, string> = {
    reunion: 'bg-info-fondo text-info',
    recorrido: 'bg-ok-fondo text-ok',
    evento_publico: 'bg-alerta-fondo text-alerta',
    medios: 'bg-consulta-fondo text-consulta',
    institucional: 'bg-noche text-white',
};

export function ChipTipo({ tipo }: { tipo: TipoEvento }) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2 py-0.5 text-[0.72rem] font-semibold uppercase',
                COLOR_TIPO[tipo],
            )}
        >
            {TIPOS[tipo]}
        </span>
    );
}

/** "Reprogramada ×n", "Realizada · n asistentes", "Cancelada" y "Prioridad alta". */
export function ChipsEstado({ evento }: { evento: EventoAgenda }) {
    return (
        <>
            {evento.estado === 'reprogramada' && (
                <Chip variante="dup">
                    Reprogramada ×{evento.reprogramaciones}
                </Chip>
            )}
            {evento.estado === 'realizada' && (
                <Chip variante="ok">
                    Realizada · {evento.asistentes_reales ?? 0} asistentes
                </Chip>
            )}
            {evento.estado === 'cancelada' && (
                <Chip variante="mal">Cancelada</Chip>
            )}
            {evento.prioridad === 'alta' && evento.estado !== 'cancelada' && (
                <Chip variante="mal">Prioridad alta</Chip>
            )}
        </>
    );
}

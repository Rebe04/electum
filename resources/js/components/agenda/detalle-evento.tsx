import { MessageCircle } from 'lucide-react';
import { ChipsEstado, ChipTipo } from '@/components/agenda/chips-evento';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { num } from '@/lib/formato';
import type { EventoAgenda } from '@/types/agenda';
import { PRIORIDADES, RECORDATORIOS } from '@/types/agenda';

export type AccionEvento = 'editar' | 'reprogramar' | 'realizado' | 'cancelar';

type Props = {
    evento: EventoAgenda;
    gestionar: boolean;
    onAccion: (accion: AccionEvento) => void;
    onCerrar: () => void;
};

function Dato({
    titulo,
    children,
}: {
    titulo: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-sm text-suave">{titulo}</dt>
            <dd>{children}</dd>
        </div>
    );
}

/** Detalle de un evento con sus acciones (RF-AGE-02…06). */
export default function DetalleEvento({
    evento,
    gestionar,
    onAccion,
    onCerrar,
}: Props) {
    const pendiente =
        evento.estado === 'programada' || evento.estado === 'reprogramada';
    const recordatorio = RECORDATORIOS.find(
        (r) => r.valor === evento.recordatorio_minutos,
    )?.texto;
    const solicitante = [
        evento.solicitante.nombre,
        evento.solicitante.organizacion,
        evento.solicitante.telefono && `Tel. ${evento.solicitante.telefono}`,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={evento.titulo}
            acciones={
                <Button variant="outline" onClick={onCerrar}>
                    Cerrar
                </Button>
            }
        >
            <div className="grid gap-4">
                <div className="flex flex-wrap gap-2">
                    <ChipTipo tipo={evento.tipo} />
                    <ChipsEstado evento={evento} />
                </div>
                <dl className="grid gap-3 sm:grid-cols-2">
                    <Dato titulo="Cuándo">
                        {evento.fecha} · {evento.hora_inicio}
                        {evento.hora_fin && `–${evento.hora_fin}`}
                    </Dato>
                    <Dato titulo="Lugar">{evento.lugar}</Dato>
                    <Dato titulo="Responsable">
                        {evento.responsable
                            ? `${evento.responsable.codigo} · ${evento.responsable.nombre}${evento.responsable.telefono ? ` · Tel. ${evento.responsable.telefono}` : ''}`
                            : 'Sin responsable'}
                    </Dato>
                    {solicitante && (
                        <Dato titulo="Quién lo pidió">{solicitante}</Dato>
                    )}
                    {evento.asistentes_estimados !== null && (
                        <Dato titulo="Asistentes estimados">
                            {num(evento.asistentes_estimados)}
                        </Dato>
                    )}
                    <Dato titulo="Prioridad">
                        {PRIORIDADES[evento.prioridad]}
                    </Dato>
                    {pendiente && recordatorio && (
                        <Dato titulo="Recordatorio">{recordatorio}</Dato>
                    )}
                    {evento.objetivo && (
                        <Dato titulo="Objetivo">{evento.objetivo}</Dato>
                    )}
                    {evento.nota && <Dato titulo="Nota">{evento.nota}</Dato>}
                    {evento.motivo_cancelacion && (
                        <Dato titulo="Motivo de la cancelación">
                            {evento.motivo_cancelacion}
                        </Dato>
                    )}
                </dl>

                {(evento.whatsapp || (gestionar && pendiente)) && (
                    <div className="flex flex-wrap gap-2">
                        {evento.whatsapp && pendiente && (
                            <Button asChild>
                                <a
                                    href={evento.whatsapp}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    <MessageCircle aria-hidden="true" />
                                    Avisar por WhatsApp
                                </a>
                            </Button>
                        )}
                        {gestionar && pendiente && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => onAccion('editar')}
                                >
                                    Editar
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => onAccion('reprogramar')}
                                >
                                    Reprogramar
                                </Button>
                                {evento.empezo && (
                                    <Button
                                        variant="outline"
                                        onClick={() => onAccion('realizado')}
                                    >
                                        Marcar realizado
                                    </Button>
                                )}
                                <Button
                                    variant="outline"
                                    onClick={() => onAccion('cancelar')}
                                >
                                    Cancelar evento
                                </Button>
                            </>
                        )}
                    </div>
                )}
            </div>
        </Modal>
    );
}

export type TipoEvento =
    | 'reunion'
    | 'recorrido'
    | 'evento_publico'
    | 'medios'
    | 'institucional';

export type EstadoEvento =
    | 'programada'
    | 'reprogramada'
    | 'realizada'
    | 'cancelada';

export type Prioridad = 'baja' | 'normal' | 'alta';

/** Evento de la agenda tal como llega a la pantalla (RF-AGE-02). */
export type EventoAgenda = {
    id: number;
    titulo: string;
    tipo: TipoEvento;
    /** AAAA-MM-DD local. */
    fecha: string;
    hora_inicio: string;
    hora_fin: string | null;
    lugar: string;
    objetivo: string | null;
    nota: string | null;
    solicitante: {
        nombre: string | null;
        telefono: string | null;
        organizacion: string | null;
    };
    responsable: {
        id: number;
        codigo: string;
        nombre: string;
        telefono: string | null;
    } | null;
    asistentes_estimados: number | null;
    asistentes_reales: number | null;
    estado: EstadoEvento;
    reprogramaciones: number;
    prioridad: Prioridad;
    recordatorio_minutos: number;
    motivo_cancelacion: string | null;
    empezo: boolean;
    whatsapp: string | null;
};

/** El mes con las semanas completas que lo cubren (RF-AGE-02). */
export type CalendarioAgenda = {
    /** AAAA-MM. */
    mes: string;
    /** Lunes de la primera semana y domingo de la última (AAAA-MM-DD local). */
    desde: string;
    hasta: string;
    eventos: EventoAgenda[];
};

export type Responsable = { id: number; codigo: string; nombre: string };

export const TIPOS: Record<TipoEvento, string> = {
    reunion: 'Reunión',
    recorrido: 'Recorrido',
    evento_publico: 'Evento público',
    medios: 'Medios',
    institucional: 'Institucional',
};

export const RECORDATORIOS: { valor: number; texto: string }[] = [
    { valor: 0, texto: 'Sin recordatorio' },
    { valor: 15, texto: '15 minutos antes' },
    { valor: 30, texto: '30 minutos antes' },
    { valor: 60, texto: '1 hora antes' },
    { valor: 120, texto: '2 horas antes' },
    { valor: 1440, texto: '1 día antes' },
];

export const PRIORIDADES: Record<Prioridad, string> = {
    baja: 'Baja',
    normal: 'Normal',
    alta: 'Alta',
};

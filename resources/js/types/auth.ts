import type { Capacidades, Usuario } from '@/types/compartido';

export type Auth = {
    user: Usuario | null;
    can: Capacidades;
};

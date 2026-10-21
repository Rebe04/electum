import type { ReactNode } from 'react';
import Chip from '@/components/chip';
import { fechaHora, num } from '@/lib/formato';
import type { FilaUsuario as Fila } from '@/types/usuarios';

type Props = {
    fila: Fila;
    /** Mostrar el coordinador del líder (en "Mis líderes" siempre es quien mira). */
    conCoordinador: boolean;
    acciones: ReactNode;
};

function datos(fila: Fila, conCoordinador: boolean): string[] {
    return [
        `Usuario: ${fila.usuario}`,
        fila.telefono ? `Tel. ${fila.telefono}` : null,
        fila.rol === 'lider' && conCoordinador
            ? fila.coordinador
                ? `Coord. ${fila.coordinador.codigo} · ${fila.coordinador.nombre}`
                : 'Sin coordinador'
            : null,
        fila.rol === 'coordinador'
            ? `${num(fila.lideres)} líder(es) asignados`
            : null,
        fila.rol === 'encuestador' ||
        fila.rol === 'almacenista' ||
        fila.rol === 'coordinador_agenda' ||
        fila.rol === 'candidato'
            ? null
            : `${num(fila.registros)} registro(s)`,
        `Último acceso: ${fila.ultimo_acceso ? fechaHora(fila.ultimo_acceso) : 'nunca'}`,
    ].filter((dato): dato is string => dato !== null);
}

/** Fila de Usuarios / "Mis líderes" (RF-USU-02). */
export default function FilaUsuario({ fila, conCoordinador, acciones }: Props) {
    const titulo = `usuario-${fila.id}`;

    return (
        <li
            aria-labelledby={titulo}
            className="grid gap-2 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span id={titulo} className="font-semibold break-words">
                    {`${fila.codigo} · ${fila.nombre}`}
                </span>
                <Chip variante="rol">{fila.rol_etiqueta}</Chip>
                {!fila.activo && <Chip variante="mal">Inactivo</Chip>}
                {fila.bloqueado && <Chip variante="dup">Bloqueado</Chip>}
                {fila.cambiar_clave && (
                    <Chip variante="sinmesa">Sin primer ingreso</Chip>
                )}
                {fila.ficha_pendiente && (
                    <Chip variante="sinmesa">Ficha pendiente</Chip>
                )}
            </div>
            <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-suave">
                {datos(fila, conCoordinador).map((dato) => (
                    <span key={dato}>{dato}</span>
                ))}
            </div>
            <div className="flex flex-wrap gap-2 empty:hidden">{acciones}</div>
        </li>
    );
}

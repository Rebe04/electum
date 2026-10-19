import type { ReactNode } from 'react';
import Chip from '@/components/chip';
import { fechaHora } from '@/lib/formato';
import type { FilaReferido } from '@/types/referidos';

type Props = {
    fila: FilaReferido;
    /** Admin y coordinador: ven el líder y cuántos más tienen la cédula (RN-15). */
    supervisor: boolean;
    acciones: ReactNode;
};

/** Ayuda del chip "Duplicado": el líder nunca sabe cuántos ni quiénes (RN-15). */
function ayudaDuplicado(fila: FilaReferido, supervisor: boolean): string {
    return supervisor
        ? `Registrada también por ${fila.otros ?? 0} líder(es) más`
        : 'Otro líder también registró a esta persona';
}

function datos(fila: FilaReferido, supervisor: boolean): string[] {
    return [
        `C.C. ${fila.cedula}`,
        `Tel. ${fila.telefono}`,
        fila.mesa ? `Mesa ${fila.mesa}` : null,
        [fila.puesto, fila.municipio, fila.barrio]
            .filter((parte) => parte)
            .join(' · ') || null,
        supervisor && fila.lider
            ? `Líder: ${fila.lider.codigo} · ${fila.lider.nombre}`
            : null,
        `Registrado: ${fechaHora(fila.creado)}`,
    ].filter((dato): dato is string => dato !== null);
}

/** Registro en la lista de Registros (RF-REF-05). */
export default function TarjetaReferido({ fila, supervisor, acciones }: Props) {
    const titulo = `referido-${fila.id}`;

    return (
        <li
            aria-labelledby={titulo}
            className="grid gap-2 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span id={titulo} className="font-semibold break-words">
                    {fila.nombre_completo}
                </span>
                {fila.duplicado && fila.estado === 'activo' && (
                    <Chip
                        variante="dup"
                        titulo={ayudaDuplicado(fila, supervisor)}
                    >
                        Duplicado
                    </Chip>
                )}
                {fila.estado === 'descartado' && (
                    <Chip variante="mal">Descartado</Chip>
                )}
                {!fila.mesa && <Chip variante="sinmesa">Sin mesa</Chip>}
                {fila.telefono_repetido && (
                    <Chip
                        variante="dup"
                        titulo="Otra persona registrada tiene este mismo teléfono"
                    >
                        Teléfono repetido
                    </Chip>
                )}
            </div>
            <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-suave">
                {datos(fila, supervisor).map((dato) => (
                    <span key={dato} className="break-words">
                        {dato}
                    </span>
                ))}
            </div>
            {fila.motivo && (
                <p className="text-sm text-suave">{`Motivo: ${fila.motivo}`}</p>
            )}
            <div className="flex flex-wrap gap-2 empty:hidden">{acciones}</div>
        </li>
    );
}

import type { ReactNode } from 'react';
import Chip from '@/components/chip';

type Props = {
    nombre: string;
    activo: boolean;
    meta: string[];
    acciones: ReactNode;
};

/** Elemento de una lista o candidato (doc 06 §4 `FilaLista`/`FilaCandidato`, RF-LIS-01). */
export default function FilaLista({ nombre, activo, meta, acciones }: Props) {
    return (
        <li className="grid gap-2 border-t border-borde py-3 first:border-t-0">
            <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium break-words">{nombre}</span>
                <Chip variante={activo ? 'ok' : 'sinmesa'}>
                    {activo ? 'Activo' : 'Inactivo'}
                </Chip>
            </div>
            {meta.length > 0 && (
                <p className="text-sm text-suave">{meta.join(' · ')}</p>
            )}
            <div className="flex flex-wrap gap-2">{acciones}</div>
        </li>
    );
}

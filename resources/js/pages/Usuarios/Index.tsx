import { Head } from '@inertiajs/react';
import type {
    CoordinadorOpcion,
    FiltrosUsuarios,
    FilaUsuario,
    RolUsuario,
} from '@/types/usuarios';

type Props = {
    filas: FilaUsuario[];
    filtros: FiltrosUsuarios;
    /** Siguiente código sugerido por rol (solo admin). */
    siguiente: Record<RolUsuario, string> | null;
    coordinadores: CoordinadorOpcion[];
};

// RF-USU-02 · doc 06 §5.7. La pantalla completa (filtros, modales, carga masiva) llega en la tarea 5 de F5.
export default function UsuariosIndex({ filas }: Props) {
    return (
        <>
            <Head title="Usuarios" />
            <ul className="grid gap-2">
                {filas.map((fila) => (
                    <li key={fila.id}>{`${fila.codigo} · ${fila.nombre}`}</li>
                ))}
            </ul>
        </>
    );
}

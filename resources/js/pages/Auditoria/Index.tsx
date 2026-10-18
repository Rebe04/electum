import { Head, Link, router } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { fechaHora, num } from '@/lib/formato';
import { index } from '@/routes/auditoria';
import type { Paginador } from '@/types';

type Fila = {
    id: number;
    fecha: string;
    usuario: { codigo: string; nombre: string } | null;
    accion: string;
    etiqueta: string;
    detalle: string | null;
    ip: string | null;
};

type Filtros = { usuario: number | null; accion: string | null };

type Props = {
    filas: Paginador<Fila>;
    filtros: Filtros;
    acciones: { accion: string; etiqueta: string }[];
    usuarios: { id: number; codigo: string; nombre: string }[];
};

const enlace =
    'inline-flex min-h-11 items-center rounded-control px-3 font-semibold text-primario hover:bg-info-fondo';
const celda = 'border-b border-borde px-2 py-2 text-left align-top';

function filtrar(filtros: Filtros) {
    router.get(
        index.url(),
        {
            ...(filtros.usuario && { usuario: filtros.usuario }),
            ...(filtros.accion && { accion: filtros.accion }),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

// RF-AUD-01 · admin. El catálogo de etiquetas (RF-AUD-02) lo pone el servidor.
export default function AuditoriaIndex({
    filas,
    filtros,
    acciones,
    usuarios,
}: Props) {
    return (
        <>
            <Head title="Auditoría" />

            <div className="grid gap-4">
                <div>
                    <h1 className="font-semibold">Auditoría</h1>
                    <p className="text-suave">
                        Todo lo que se hace en la aplicación queda registrado:
                        quién, qué, cuándo y desde qué conexión.
                    </p>
                </div>

                <section
                    aria-label="Filtros"
                    className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:grid-cols-2 sm:p-4"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="filtro-usuario">Usuario</Label>
                        <NativeSelect
                            id="filtro-usuario"
                            value={filtros.usuario ?? ''}
                            onChange={(e) =>
                                filtrar({
                                    ...filtros,
                                    usuario:
                                        e.target.value === ''
                                            ? null
                                            : Number(e.target.value),
                                })
                            }
                        >
                            <option value="">Todos los usuarios</option>
                            {usuarios.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {`${u.codigo} · ${u.nombre}`}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="filtro-accion">Acción</Label>
                        <NativeSelect
                            id="filtro-accion"
                            value={filtros.accion ?? ''}
                            onChange={(e) =>
                                filtrar({
                                    ...filtros,
                                    accion:
                                        e.target.value === ''
                                            ? null
                                            : e.target.value,
                                })
                            }
                        >
                            <option value="">Todas las acciones</option>
                            {acciones.map((a) => (
                                <option key={a.accion} value={a.accion}>
                                    {a.etiqueta}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </section>

                <section
                    aria-label="Eventos"
                    className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4"
                >
                    {filas.data.length === 0 ? (
                        <p className="py-6 text-center text-suave">
                            No hay eventos con estos filtros.
                        </p>
                    ) : (
                        <div
                            className="overflow-x-auto"
                            role="region"
                            aria-label="Tabla con desplazamiento horizontal"
                            tabIndex={0}
                        >
                            <table
                                aria-label="Eventos de auditoría"
                                className="w-full min-w-max border-collapse text-sm"
                            >
                                <thead>
                                    <tr className="text-suave">
                                        {[
                                            'Fecha',
                                            'Usuario',
                                            'Acción',
                                            'Detalle',
                                            'IP',
                                        ].map((t) => (
                                            <th
                                                key={t}
                                                scope="col"
                                                className={`${celda} font-semibold`}
                                            >
                                                {t}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {filas.data.map((f) => (
                                        <tr key={f.id}>
                                            <td
                                                className={`${celda} whitespace-nowrap`}
                                            >
                                                {fechaHora(f.fecha)}
                                            </td>
                                            <td className={celda}>
                                                {f.usuario
                                                    ? `${f.usuario.codigo} · ${f.usuario.nombre}`
                                                    : '—'}
                                            </td>
                                            <td className={celda}>
                                                {f.etiqueta}
                                            </td>
                                            <td
                                                className={`${celda} max-w-md break-words whitespace-normal`}
                                            >
                                                {f.detalle ?? ''}
                                            </td>
                                            <td className={celda}>
                                                {f.ip ?? ''}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    <nav
                        aria-label="Paginación"
                        className="flex flex-wrap items-center justify-center gap-2 text-sm"
                    >
                        {filas.prev_page_url && (
                            <Link href={filas.prev_page_url} className={enlace}>
                                ‹ Más recientes
                            </Link>
                        )}
                        <span className="text-suave">{`${num(filas.total)} eventos`}</span>
                        {filas.next_page_url && (
                            <Link href={filas.next_page_url} className={enlace}>
                                Anteriores ›
                            </Link>
                        )}
                    </nav>
                </section>
            </div>
        </>
    );
}

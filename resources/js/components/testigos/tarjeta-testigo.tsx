import type { ReactNode } from 'react';
import Chip from '@/components/chip';
import { fechaHora, num } from '@/lib/formato';
import type { FilaTestigo } from '@/types/testigos';

/** Testigo en el listado (RF-TES-03): datos, chips de estado y acciones según el rol. */
export default function TarjetaTestigo({
    fila,
    acciones,
}: {
    fila: FilaTestigo;
    acciones: ReactNode;
}) {
    const titulo = `testigo-${fila.id}`;
    const datos = [
        `C.C. ${fila.cedula}`,
        fila.telefono ? `Tel. ${fila.telefono}` : null,
        fila.correo,
        [fila.puesto, fila.municipio].filter(Boolean).join(' · ') || null,
        fila.observaciones,
        fila.registrado_por
            ? `Registrado por ${fila.registrado_por.codigo} · ${fila.registrado_por.nombre}`
            : null,
    ].filter((d): d is string => Boolean(d));

    return (
        <li
            aria-labelledby={titulo}
            className="grid gap-2 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span id={titulo} className="font-semibold break-words">
                    {fila.nombre_completo}
                </span>
                {fila.responsabilidad && (
                    <Chip variante="rol">{fila.responsabilidad}</Chip>
                )}
                {!fila.activo && <Chip variante="mal">Retirado</Chip>}
                {fila.mesas === null ? (
                    <Chip variante="sinmesa">Sin mesa</Chip>
                ) : (
                    <Chip variante="ok">{`Mesa(s) ${fila.mesas_texto}`}</Chip>
                )}
            </div>
            <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-suave">
                {datos.map((dato) => (
                    <span key={dato} className="break-words">
                        {dato}
                    </span>
                ))}
            </div>
            <div className="flex flex-wrap gap-2 text-sm">
                {fila.acceso ? (
                    <>
                        <Chip variante="ok">Con acceso</Chip>
                        <span className="text-suave">{`Usuario ${fila.acceso.usuario}`}</span>
                        <span className="text-suave">
                            {fila.acceso.ultimo_acceso
                                ? `Último ingreso ${fechaHora(fila.acceso.ultimo_acceso)}`
                                : 'Aún no ha ingresado'}
                        </span>
                    </>
                ) : (
                    <Chip variante="sinmesa">Sin acceso a la app</Chip>
                )}
                {fila.reportes > 0 && (
                    <span className="text-suave">{`${num(fila.reportes)} mesa(s) reportada(s)`}</span>
                )}
            </div>
            <div className="flex flex-wrap gap-2 empty:hidden">{acciones}</div>
        </li>
    );
}

import Chip from '@/components/chip';
import { Button } from '@/components/ui/button';
import { fechaHora } from '@/lib/formato';
import type { GrupoCruce, RegistroCruce } from '@/types/duplicados';

const ROLES = { admin: 'Administrador', coordinador: 'Coordinador' } as const;

type Props = {
    grupo: GrupoCruce;
    onAsignar: (registro: RegistroCruce) => void;
};

function datos(registro: RegistroCruce, nombre: string): string[] {
    return [
        // La misma cédula puede venir escrita con otro nombre en cada registro.
        registro.nombre_completo !== nombre
            ? `Nombre: ${registro.nombre_completo}`
            : null,
        `Tel. ${registro.telefono}`,
        registro.mesa ? `Mesa ${registro.mesa}` : null,
        [registro.puesto, registro.municipio, registro.barrio]
            .filter((parte) => parte)
            .join(' · ') || null,
        `Registrado: ${fechaHora(registro.creado)}`,
    ].filter((dato): dato is string => dato !== null);
}

/** Un cruce (RF-DUP-01): la persona y sus registros activos, uno por líder. */
export default function GrupoDuplicado({ grupo, onAsignar }: Props) {
    const titulo = `cruce-${grupo.cedula}`;

    return (
        <li
            aria-labelledby={titulo}
            className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta"
        >
            <div className="flex flex-wrap items-center gap-2">
                <span id={titulo} className="font-semibold break-words">
                    {grupo.nombre}
                </span>
                <Chip variante="rol">{`C.C. ${grupo.cedula}`}</Chip>
                <Chip variante="dup">{`${grupo.registros.length} líderes`}</Chip>
            </div>

            {!grupo.puede_resolver && (
                <p className="rounded-control bg-alerta-fondo p-3 text-sm text-alerta">
                    Este cruce involucra líderes de otro coordinador. Lo
                    resuelve el administrador.
                </p>
            )}

            <ul className="grid gap-2">
                {grupo.registros.map((registro) => {
                    const lider = `${registro.lider.codigo} · ${registro.lider.nombre}`;
                    const rol =
                        registro.lider.rol === 'lider'
                            ? null
                            : ROLES[registro.lider.rol];

                    return (
                        <li
                            key={registro.id}
                            className="grid gap-1 rounded-control border border-borde p-3"
                        >
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-semibold break-words">
                                    {lider}
                                </span>
                                {rol && <Chip variante="rol">{rol}</Chip>}
                                {!registro.mesa && (
                                    <Chip variante="sinmesa">Sin mesa</Chip>
                                )}
                            </div>
                            <span className="text-sm text-suave">
                                {registro.coordinador
                                    ? `Coord. ${registro.coordinador.codigo} · ${registro.coordinador.nombre}`
                                    : 'Sin coordinador'}
                            </span>
                            <div className="flex flex-wrap gap-x-3 gap-y-1 text-sm text-suave">
                                {datos(registro, grupo.nombre).map((dato) => (
                                    <span key={dato} className="break-words">
                                        {dato}
                                    </span>
                                ))}
                            </div>
                            {grupo.puede_resolver && (
                                <Button
                                    variant="outline"
                                    className="mt-1 w-full sm:w-auto sm:justify-self-start"
                                    aria-label={`Asignar a este líder: ${lider}`}
                                    onClick={() => onAsignar(registro)}
                                >
                                    Asignar a este líder
                                </Button>
                            )}
                        </li>
                    );
                })}
            </ul>
        </li>
    );
}

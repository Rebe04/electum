import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import Confirmar from '@/components/confirmar';
import GrupoDuplicado from '@/components/duplicados/grupo-duplicado';
import Paginacion from '@/components/paginacion';
import { mostrarAviso } from '@/lib/avisos';
import { num } from '@/lib/formato';
import { resolver } from '@/routes/duplicados';
import type { Paginador } from '@/types';
import type { GrupoCruce, RegistroCruce } from '@/types/duplicados';

type Props = {
    grupos: Paginador<GrupoCruce>;
};

type Eleccion = { grupo: GrupoCruce; registro: RegistroCruce };

/** Resuelve el cruce; un rechazo del servidor (p. ej. ya lo resolvió otro) llega como aviso. */
function resolverCruce({ grupo, registro }: Eleccion): Promise<boolean> {
    return new Promise((terminar) => {
        router.post(
            resolver.url(),
            { cedula: grupo.cedula, conservar_id: registro.id },
            {
                preserveScroll: true,
                onError: (errores: Record<string, string>) => {
                    const [mensaje] = Object.values(errores);

                    if (mensaje) {
                        mostrarAviso({ tipo: 'error', mensaje });
                    }
                },
                onFinish: () => terminar(true),
            },
        );
    });
}

// RF-DUP-01…02 · doc 06 §5.5. El alcance (RN-02) y quién puede resolver los decide el servidor.
export default function DuplicadosIndex({ grupos }: Props) {
    const [eleccion, setEleccion] = useState<Eleccion | null>(null);

    return (
        <>
            <Head title="Cruces de duplicados" />

            <div className="grid gap-4">
                <div>
                    <h1 className="font-semibold">Cruces de duplicados</h1>
                    <p className="text-suave">
                        Personas registradas por más de un líder. Elija con cuál
                        líder se queda cada persona; los demás registros se
                        descartan.
                    </p>
                    <p className="text-suave">{`${num(grupos.total)} persona(s) con cruce.`}</p>
                </div>

                {grupos.data.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-6 text-center text-ok shadow-tarjeta">
                        ✓ No hay cruces pendientes.
                    </p>
                ) : (
                    <ul className="grid items-start gap-3 lg:grid-cols-2">
                        {grupos.data.map((grupo) => (
                            <GrupoDuplicado
                                key={grupo.cedula}
                                grupo={grupo}
                                onAsignar={(registro) =>
                                    setEleccion({ grupo, registro })
                                }
                            />
                        ))}
                    </ul>
                )}

                <Paginacion paginador={grupos} />
            </div>

            <Confirmar
                abierto={eleccion !== null}
                onCerrar={() => setEleccion(null)}
                titulo="Resolver cruce"
                mensaje={
                    eleccion
                        ? `${eleccion.grupo.nombre} quedará asignada a ${eleccion.registro.lider.codigo} · ${eleccion.registro.lider.nombre}. Los otros registros se descartarán.`
                        : ''
                }
                textoConfirmar="Resolver cruce"
                onConfirmar={() => (eleccion ? resolverCruce(eleccion) : false)}
            />
        </>
    );
}

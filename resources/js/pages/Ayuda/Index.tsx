import { Head, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useEffect } from 'react';
import { prepararPaginaSinSenal } from '@/lib/paginas-sin-senal';
import type { Ayuda } from '@/types/ayuda';

/**
 * Guía de uso del rol (RF-SIS-11): una sección por tarea, que se abre al tocarla. Testigos y
 * encuestadores la pueden abrir sin señal en la calle (RF-SIS-08).
 */
export default function AyudaIndex({ intro, secciones }: Ayuda) {
    const { can } = usePage().props.auth;
    const enLaCalle = can['reportar-e14'] === true || can.encuestar === true;

    useEffect(() => {
        if (enLaCalle) {
            return prepararPaginaSinSenal();
        }
    }, [enLaCalle]);

    return (
        <>
            <Head title="Ayuda" />

            <div className="mx-auto grid max-w-[720px] gap-4">
                <header>
                    <h1 className="font-semibold">Ayuda</h1>
                    <p className="text-suave">{intro}</p>
                </header>

                <div className="grid gap-2">
                    {secciones.map((seccion, i) => (
                        <details
                            key={seccion.titulo}
                            open={i === 0}
                            className="group rounded-tarjeta bg-superficie shadow-tarjeta"
                        >
                            <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 py-3 font-semibold [&::-webkit-details-marker]:hidden">
                                <h2>{seccion.titulo}</h2>
                                <ChevronDown
                                    aria-hidden="true"
                                    className="size-5 shrink-0 text-suave transition-transform group-open:rotate-180"
                                />
                            </summary>
                            <div className="grid gap-3 px-4 pb-4">
                                {seccion.texto && <p>{seccion.texto}</p>}
                                {seccion.pasos.length > 0 && (
                                    <ol className="grid list-decimal gap-2 pl-5">
                                        {seccion.pasos.map((paso) => (
                                            <li key={paso}>{paso}</li>
                                        ))}
                                    </ol>
                                )}
                            </div>
                        </details>
                    ))}
                </div>
            </div>
        </>
    );
}

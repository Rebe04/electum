import { num } from '@/lib/formato';
import type { PersonaBuscada } from '@/types/almacen';

/** La persona encontrada por su cédula y lo que tiene en su poder (RF-ALM-05). */
export default function TarjetaPersona({
    persona,
}: {
    persona: PersonaBuscada;
}) {
    return (
        <div
            aria-live="polite"
            className="grid gap-1 rounded-control border border-borde bg-superficie px-3 py-2"
        >
            <p className="font-semibold">
                {persona.nombre}{' '}
                <span className="font-normal text-suave">
                    · C.C. {persona.cedula}
                </span>
            </p>
            <p className="text-sm text-suave">
                {[persona.etiqueta, persona.lugar].filter(Boolean).join(' · ')}
            </p>
            {persona.tenencias.length > 0 && (
                <p className="text-sm">
                    Tiene en su poder:{' '}
                    {persona.tenencias
                        .map((t) => `${num(t.cantidad)} ${t.nombre}`)
                        .join(', ')}
                </p>
            )}
        </div>
    );
}

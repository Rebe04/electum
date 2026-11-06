import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import type { BorradorConsulta } from '@/lib/consultas';
import { cn } from '@/lib/utils';
import type { BarrioAsignado, ConsultaEnCampo } from '@/types/consultas';

type Paso = 'aviso' | 'barrio' | number | 'revision';

type Props = {
    consulta: ConsultaEnCampo;
    /** Una consulta sin terminar que se retoma (RF-CON-11). */
    borrador?: BorradorConsulta | null;
    /** Cada respuesta tocada: para guardar el avance en el celular. */
    onAvance?: (borrador: BorradorConsulta) => void;
    onCancelar: () => void;
    /** Guarda la consulta (con o sin señal); al terminar vuelve a Mis barrios. */
    onGuardar: (
        barrio: BarrioAsignado,
        respuestas: Record<string, string>,
    ) => Promise<void>;
};

const opcion = (elegida: boolean) =>
    cn(
        'flex min-h-14 w-full items-center rounded-xl border-2 px-4 py-3 text-left text-[1.05rem] font-semibold',
        elegida
            ? 'border-consulta bg-consulta-fondo text-texto'
            : 'border-borde bg-superficie text-texto hover:border-consulta',
    );

/**
 * Flujo de una consulta (RF-CON-11): aviso de anonimato, barrio, sus preguntas de un toque y
 * revisión. Es un estado de la página (no navega): funciona sin señal. No pide ni guarda nada de
 * la persona consultada (RN-19).
 */
export default function FlujoConsulta({
    consulta,
    borrador,
    onAvance,
    onCancelar,
    onGuardar,
}: Props) {
    const [paso, setPaso] = useState<Paso>(borrador?.paso ?? 'aviso');
    const [barrio, setBarrio] = useState<BarrioAsignado | null>(
        consulta.barrios.find((b) => b.id === borrador?.barrio_id) ??
            (consulta.barrios.length === 1
                ? (consulta.barrios[0] ?? null)
                : null),
    );
    const [respuestas, setRespuestas] = useState<Record<string, string>>(
        borrador?.respuestas ?? {},
    );
    const [guardando, setGuardando] = useState(false);
    const total = consulta.preguntas.length;

    // Cada paso empieza arriba: con muchas opciones, la siguiente pregunta no queda a media pantalla.
    useEffect(() => {
        if (
            typeof window.scrollTo === 'function' &&
            !navigator.userAgent.includes('jsdom')
        ) {
            window.scrollTo({ top: 0 });
        }
    }, [paso]);

    const cancelar = (
        <Button
            variant="ghost"
            className="min-h-11 justify-self-start"
            onClick={onCancelar}
        >
            Cancelar consulta
        </Button>
    );

    if (paso === 'aviso') {
        return (
            <section className="grid gap-4" aria-labelledby="flujo-titulo">
                <h1 id="flujo-titulo" className="text-[1.3rem] font-semibold">
                    Antes de preguntar
                </h1>
                <p className="rounded-xl bg-consulta-fondo p-4 text-[1.05rem]">
                    <strong>Lea esto a la persona:</strong> Es una consulta
                    anónima: no le pedimos nombre, cédula ni teléfono. Sus
                    respuestas son solo para uso interno de la campaña.
                </p>
                <Button
                    className="min-h-14 bg-consulta text-[1.05rem] text-white hover:bg-consulta/90"
                    onClick={() => setPaso('barrio')}
                >
                    Continuar
                </Button>
                <Button
                    variant="outline"
                    className="min-h-12"
                    onClick={onCancelar}
                >
                    Cancelar
                </Button>
            </section>
        );
    }

    if (paso === 'barrio') {
        return (
            <section className="grid gap-4" aria-labelledby="flujo-titulo">
                <h1 id="flujo-titulo" className="text-[1.3rem] font-semibold">
                    Barrio de la consulta
                </h1>
                <div
                    className="grid gap-2"
                    role="radiogroup"
                    aria-labelledby="flujo-titulo"
                >
                    {consulta.barrios.map((b) => (
                        <button
                            key={b.id}
                            type="button"
                            role="radio"
                            aria-checked={barrio?.id === b.id}
                            className={opcion(barrio?.id === b.id)}
                            onClick={() => setBarrio(b)}
                        >
                            {b.nombre}
                        </button>
                    ))}
                </div>
                <Button
                    className="min-h-14 bg-consulta text-[1.05rem] text-white hover:bg-consulta/90"
                    disabled={barrio === null}
                    onClick={() => setPaso(0)}
                >
                    Iniciar consulta
                </Button>
                <Button
                    variant="outline"
                    className="min-h-12"
                    onClick={onCancelar}
                >
                    Cancelar
                </Button>
            </section>
        );
    }

    if (paso === 'revision') {
        async function guardar() {
            if (barrio === null) {
                return;
            }

            setGuardando(true);

            try {
                await onGuardar(barrio, respuestas);
            } finally {
                setGuardando(false);
            }
        }

        return (
            <section className="grid gap-4" aria-labelledby="flujo-titulo">
                <h1 id="flujo-titulo" className="text-[1.3rem] font-semibold">
                    Revise y guarde
                </h1>
                <dl className="grid gap-3 rounded-xl bg-superficie p-4 shadow-tarjeta">
                    <div>
                        <dt className="text-sm text-suave">Barrio</dt>
                        <dd className="font-semibold">{barrio?.nombre}</dd>
                    </div>
                    {consulta.preguntas.map((p, i) => (
                        <div key={p.id}>
                            <dt className="text-sm text-suave">
                                {i + 1}. {p.texto}
                            </dt>
                            <dd className="font-semibold">
                                {
                                    p.opciones.find(
                                        (o) =>
                                            String(o.id) ===
                                            respuestas[String(p.id)],
                                    )?.texto
                                }
                            </dd>
                        </div>
                    ))}
                </dl>
                <Button
                    className="min-h-14 bg-consulta text-[1.05rem] text-white hover:bg-consulta/90"
                    disabled={guardando}
                    onClick={() => void guardar()}
                >
                    {guardando && <Spinner />}
                    Guardar consulta
                </Button>
                <Button
                    variant="outline"
                    className="min-h-12"
                    disabled={guardando}
                    onClick={() => setPaso(total - 1)}
                >
                    ‹ Corregir
                </Button>
                {cancelar}
            </section>
        );
    }

    const pregunta = consulta.preguntas[paso];

    if (pregunta === undefined) {
        return null;
    }

    const clave = String(pregunta.id);

    return (
        <section className="grid gap-4" aria-labelledby="flujo-titulo">
            <div className="grid gap-2">
                <p className="text-sm font-semibold text-suave">
                    Pregunta {paso + 1} de {total}
                </p>
                <div
                    className="h-2 overflow-hidden rounded-full bg-neutro-fondo"
                    role="progressbar"
                    aria-valuemin={0}
                    aria-valuemax={total}
                    aria-valuenow={paso + 1}
                    aria-label="Avance de la consulta"
                >
                    <div
                        className="h-full rounded-full bg-consulta"
                        style={{ width: `${((paso + 1) / total) * 100}%` }}
                    />
                </div>
            </div>
            <h1 id="flujo-titulo" className="text-[1.3rem] font-semibold">
                {pregunta.texto}
            </h1>
            <div
                className="grid gap-2"
                role="radiogroup"
                aria-labelledby="flujo-titulo"
            >
                {pregunta.opciones.map((o) => {
                    const valor = String(o.id);

                    return (
                        <button
                            key={valor}
                            type="button"
                            role="radio"
                            aria-checked={respuestas[clave] === valor}
                            className={opcion(respuestas[clave] === valor)}
                            onClick={() => {
                                const nuevas = {
                                    ...respuestas,
                                    [clave]: valor,
                                };
                                const siguiente =
                                    paso + 1 < total ? paso + 1 : 'revision';

                                setRespuestas(nuevas);
                                setPaso(siguiente);

                                if (barrio !== null) {
                                    onAvance?.({
                                        consulta_id: consulta.id,
                                        barrio_id: barrio.id,
                                        barrio: barrio.nombre,
                                        paso: siguiente,
                                        respuestas: nuevas,
                                    });
                                }
                            }}
                        >
                            {o.texto}
                        </button>
                    );
                })}
            </div>
            <Button
                variant="outline"
                className="min-h-12"
                onClick={() => setPaso(paso === 0 ? 'barrio' : paso - 1)}
            >
                {paso === 0 ? '‹ Cambiar barrio' : '‹ Pregunta anterior'}
            </Button>
            {cancelar}
        </section>
    );
}

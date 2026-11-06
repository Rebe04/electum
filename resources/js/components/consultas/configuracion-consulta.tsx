import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CamposConsulta, {
    paraEditar,
    paraEnviar,
} from '@/components/consultas/campos-consulta';
import type { DatosConsulta } from '@/components/consultas/campos-consulta';
import Confirmar from '@/components/confirmar';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { mostrarAviso } from '@/lib/avisos';
import { destroy, estado, update } from '@/routes/consultas';
import type { ConsultaDetalle } from '@/types/consultas';

type Props = { consulta: ConsultaDetalle };

type Accion = 'cerrar' | 'reabrir' | 'eliminar';

/** Una acción sobre la consulta; un rechazo del servidor llega como aviso de error. */
function visitar(metodo: 'post' | 'delete', url: string, datos = {}) {
    return new Promise<boolean>((terminar) => {
        const opciones = {
            preserveScroll: true,
            onError: (errores: Record<string, string>) => {
                const [mensaje] = Object.values(errores);
                if (mensaje) {
                    mostrarAviso({ tipo: 'error', mensaje });
                }
            },
            onFinish: () => terminar(true),
        };

        if (metodo === 'post') {
            router.post(url, datos, opciones);
        } else {
            router.delete(url, opciones);
        }
    });
}

/** Pestaña Configuración (RF-CON-03, RF-CON-04): editar, cerrar o reabrir y eliminar. */
export default function ConfiguracionConsulta({ consulta }: Props) {
    const [accion, setAccion] = useState<Accion | null>(null);
    const form = useForm<DatosConsulta>({
        nombre: consulta.nombre,
        preguntas: paraEditar(consulta.preguntas),
        opcion_campana: consulta.opcion_campana ?? '',
    });
    const abierta = consulta.estado === 'abierta';

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.transform(paraEnviar);
        form.put(update.url(consulta.id), { preserveScroll: true });
    }

    return (
        <div className="grid gap-4">
            <form
                onSubmit={guardar}
                noValidate
                className="grid gap-4 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4"
            >
                {consulta.tiene_respuestas && (
                    <p
                        role="note"
                        className="rounded-lg bg-alerta-fondo p-3 text-sm text-alerta"
                    >
                        La consulta ya tiene respuestas: puede agregar opciones
                        y reordenar, pero no cambiar ni quitar lo existente, ni
                        agregar preguntas.
                    </p>
                )}
                <CamposConsulta
                    id={`consulta-${consulta.id}`}
                    datos={form.data}
                    errores={form.errors}
                    conRespuestas={consulta.tiene_respuestas}
                    onCambiar={(cambios) =>
                        form.setData({ ...form.data, ...cambios })
                    }
                />
                <div className="flex justify-end">
                    <Button
                        type="submit"
                        className="bg-consulta text-white hover:bg-consulta/90"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar cambios
                    </Button>
                </div>
            </form>

            <div className="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    onClick={() => setAccion(abierta ? 'cerrar' : 'reabrir')}
                >
                    {abierta ? 'Cerrar consulta' : 'Reabrir consulta'}
                </Button>
                {!consulta.tiene_respuestas && (
                    <Button
                        variant="destructive"
                        onClick={() => setAccion('eliminar')}
                    >
                        Eliminar consulta
                    </Button>
                )}
            </div>

            <Confirmar
                abierto={accion === 'cerrar' || accion === 'reabrir'}
                onCerrar={() => setAccion(null)}
                titulo={abierta ? 'Cerrar consulta' : 'Reabrir consulta'}
                mensaje={
                    abierta
                        ? 'Los encuestadores ya no podrán enviar respuestas. Las que tengan guardadas sin enviar llegarán como "por revisar". Los resultados se conservan.'
                        : 'Los encuestadores podrán volver a enviar respuestas.'
                }
                textoConfirmar={
                    abierta ? 'Cerrar consulta' : 'Reabrir consulta'
                }
                onConfirmar={() =>
                    visitar('post', estado.url(consulta.id), {
                        estado: abierta ? 'cerrada' : 'abierta',
                    })
                }
            />
            <Confirmar
                abierto={accion === 'eliminar'}
                onCerrar={() => setAccion(null)}
                titulo={`¿Eliminar "${consulta.nombre}"?`}
                mensaje="Se eliminan también sus barrios asignados. Si después llegan respuestas guardadas en un celular, se avisará en la lista de consultas."
                textoConfirmar="Eliminar"
                peligro
                onConfirmar={() => visitar('delete', destroy.url(consulta.id))}
            />
        </div>
    );
}

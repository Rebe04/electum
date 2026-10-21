import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import InputError from '@/components/input-error';
import Confirmar from '@/components/confirmar';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { cancelar, realizado, reprogramar } from '@/routes/agenda/eventos';
import type { EventoAgenda } from '@/types/agenda';

type Props = { evento: EventoAgenda; hoy: string; onCerrar: () => void };

/** Reprogramar (RF-AGE-04): nueva fecha y hora; el cruce se confirma como al crear. */
export function ReprogramarEvento({ evento, hoy, onCerrar }: Props) {
    const form = useForm({
        fecha: evento.fecha < hoy ? hoy : evento.fecha,
        hora_inicio: evento.hora_inicio,
        hora_fin: evento.hora_fin ?? '',
        confirmar_cruce: false,
    });
    const [cruce, setCruce] = useState<string | null>(null);

    function enviar(confirmado: boolean) {
        form.transform((d) => ({ ...d, confirmar_cruce: confirmado }));
        form.post(reprogramar.url(evento.id), {
            preserveScroll: true,
            onSuccess: onCerrar,
            onError: (errores) => setCruce(errores.confirmar_cruce ?? null),
        });
    }

    function guardar(e: FormEvent) {
        e.preventDefault();
        enviar(false);
    }

    return (
        <>
            <Modal
                abierto
                onCerrar={onCerrar}
                titulo="Reprogramar"
                descripcion={`${evento.titulo}. El evento queda como reprogramado y cuenta cuántas veces se movió.`}
                acciones={
                    <>
                        <Button variant="outline" onClick={onCerrar}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form="form-reprogramar"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Reprogramar
                        </Button>
                    </>
                }
            >
                <form
                    id="form-reprogramar"
                    onSubmit={guardar}
                    className="grid gap-3"
                >
                    <EstadoCambiado errores={form.errors} />
                    <Campo
                        id="reprogramar-fecha"
                        etiqueta="Nueva fecha"
                        error={form.errors.fecha}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="date"
                                min={hoy}
                                value={form.data.fecha}
                                onChange={(e) =>
                                    form.setData('fecha', e.target.value)
                                }
                                required
                                autoFocus
                            />
                        )}
                    </Campo>
                    <div className="grid grid-cols-2 gap-3">
                        <Campo
                            id="reprogramar-inicio"
                            etiqueta="Hora de inicio"
                            error={form.errors.hora_inicio}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="time"
                                    value={form.data.hora_inicio}
                                    onChange={(e) =>
                                        form.setData(
                                            'hora_inicio',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            )}
                        </Campo>
                        <Campo
                            id="reprogramar-fin"
                            etiqueta="Hora de fin"
                            opcional
                            error={form.errors.hora_fin}
                        >
                            {(control) => (
                                <Input
                                    {...control}
                                    type="time"
                                    value={form.data.hora_fin}
                                    onChange={(e) =>
                                        form.setData('hora_fin', e.target.value)
                                    }
                                />
                            )}
                        </Campo>
                    </div>
                </form>
            </Modal>
            <Confirmar
                abierto={cruce !== null}
                titulo="Cruce de horario"
                mensaje={cruce ?? ''}
                textoConfirmar="Guardar de todos modos"
                onCerrar={() => setCruce(null)}
                onConfirmar={() => {
                    setCruce(null);
                    enviar(true);
                }}
            />
        </>
    );
}

/** Marcar realizado con los asistentes reales (RF-AGE-05). */
export function CerrarEvento({ evento, onCerrar }: Omit<Props, 'hoy'>) {
    const form = useForm({ asistentes_reales: '' });

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.post(realizado.url(evento.id), {
            preserveScroll: true,
            onSuccess: onCerrar,
        });
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Marcar realizado"
            descripcion={evento.titulo}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="form-realizado"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar
                    </Button>
                </>
            }
        >
            <form id="form-realizado" onSubmit={guardar}>
                <EstadoCambiado errores={form.errors} />
                <Campo
                    id="realizado-asistentes"
                    etiqueta="¿Cuántas personas asistieron?"
                    error={form.errors.asistentes_reales}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="number"
                            inputMode="numeric"
                            min={0}
                            max={100000}
                            value={form.data.asistentes_reales}
                            onChange={(e) =>
                                form.setData(
                                    'asistentes_reales',
                                    e.target.value,
                                )
                            }
                            required
                            autoFocus
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

/** Cancelar con motivo (RF-AGE-05); no se deshace. */
export function CancelarEvento({ evento, onCerrar }: Omit<Props, 'hoy'>) {
    const form = useForm({ motivo: '' });

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.post(cancelar.url(evento.id), {
            preserveScroll: true,
            onSuccess: onCerrar,
        });
    }

    return (
        <Modal
            abierto
            rol="alertdialog"
            onCerrar={onCerrar}
            titulo="Cancelar evento"
            descripcion={`${evento.titulo}. Un evento cancelado no se puede reprogramar ni editar.`}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Volver
                    </Button>
                    <Button
                        type="submit"
                        form="form-cancelar"
                        variant="destructive"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Cancelar evento
                    </Button>
                </>
            }
        >
            <form id="form-cancelar" onSubmit={guardar}>
                <EstadoCambiado errores={form.errors} />
                <Campo
                    id="cancelar-motivo"
                    etiqueta="Motivo"
                    error={form.errors.motivo}
                >
                    {(control) => (
                        <Textarea
                            {...control}
                            value={form.data.motivo}
                            onChange={(e) =>
                                form.setData('motivo', e.target.value)
                            }
                            placeholder="Ej.: el salón no estaba disponible"
                            required
                            minLength={5}
                            maxLength={200}
                            rows={3}
                            autoFocus
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

/** Otro usuario cerró o canceló el evento mientras este modal estaba abierto (RF-AGE-05). */
function EstadoCambiado({
    errores,
}: {
    errores: Partial<Record<string, string>>;
}) {
    return <InputError message={errores.estado} className="sm:col-span-2" />;
}

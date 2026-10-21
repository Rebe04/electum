import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import InputError from '@/components/input-error';
import Confirmar from '@/components/confirmar';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/agenda/eventos';
import type { EventoAgenda, Responsable } from '@/types/agenda';
import { PRIORIDADES, RECORDATORIOS, TIPOS } from '@/types/agenda';

type Props = {
    /** Evento que se edita; `null` para crear. */
    evento: EventoAgenda | null;
    responsables: Responsable[];
    hoy: string;
    onCerrar: () => void;
};

/**
 * Programar o editar un evento (RF-AGE-03). Al editar no se cambian la fecha ni la hora: eso es
 * reprogramar. Si el horario se cruza con otro evento, se pide confirmar.
 */
export default function FormEvento({
    evento,
    responsables,
    hoy,
    onCerrar,
}: Props) {
    const creando = evento === null;
    const form = useForm({
        titulo: evento?.titulo ?? '',
        tipo: evento?.tipo ?? 'reunion',
        fecha: hoy,
        hora_inicio: '',
        hora_fin: '',
        lugar: evento?.lugar ?? '',
        objetivo: evento?.objetivo ?? '',
        solicitante_nombre: evento?.solicitante.nombre ?? '',
        solicitante_telefono: evento?.solicitante.telefono ?? '',
        solicitante_organizacion: evento?.solicitante.organizacion ?? '',
        responsable_id: evento?.responsable
            ? String(evento.responsable.id)
            : '',
        asistentes_estimados:
            evento?.asistentes_estimados === null || evento === null
                ? ''
                : String(evento.asistentes_estimados),
        prioridad: evento?.prioridad ?? 'normal',
        recordatorio_minutos: String(evento?.recordatorio_minutos ?? 30),
        nota: evento?.nota ?? '',
        confirmar_cruce: false,
    });
    const [cruce, setCruce] = useState<string | null>(null);
    // El responsable actual se ofrece aunque ya no esté en la lista (p. ej. inactivo).
    const opciones =
        evento?.responsable &&
        !responsables.some((r) => r.id === evento.responsable?.id)
            ? [...responsables, evento.responsable]
            : responsables;

    function enviar(confirmado: boolean) {
        form.transform((d) => ({ ...d, confirmar_cruce: confirmado }));
        const opcionesVisita = {
            preserveScroll: true,
            onSuccess: onCerrar,
            onError: (errores: Record<string, string>) =>
                setCruce(errores.confirmar_cruce ?? null),
        };

        if (creando) {
            form.post(store.url(), opcionesVisita);
        } else {
            form.put(update.url(evento.id), opcionesVisita);
        }
    }

    function guardar(e: FormEvent) {
        e.preventDefault();
        enviar(false);
    }

    const campo = (
        nombre: keyof typeof form.data,
    ): {
        value: string;
        onChange: (e: { target: { value: string } }) => void;
    } => ({
        value: String(form.data[nombre]),
        onChange: (e) => form.setData(nombre, e.target.value as never),
    });

    return (
        <>
            <Modal
                abierto
                amplio
                onCerrar={onCerrar}
                titulo={creando ? 'Nuevo evento' : 'Editar evento'}
                acciones={
                    <>
                        <Button variant="outline" onClick={onCerrar}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form="form-evento"
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Guardar
                        </Button>
                    </>
                }
            >
                <form
                    id="form-evento"
                    onSubmit={guardar}
                    className="grid gap-3 sm:grid-cols-2"
                >
                    <EstadoCambiado errores={form.errors} />
                    <Campo
                        id="evento-titulo"
                        etiqueta="Título"
                        error={form.errors.titulo}
                        className="sm:col-span-2"
                    >
                        {(control) => (
                            <Input
                                {...control}
                                {...campo('titulo')}
                                required
                                minLength={3}
                                maxLength={120}
                                placeholder="Ej.: Reunión con la JAC del barrio El Prado"
                                autoFocus
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-tipo"
                        etiqueta="Tipo"
                        error={form.errors.tipo}
                    >
                        {(control) => (
                            <NativeSelect {...control} {...campo('tipo')}>
                                {Object.entries(TIPOS).map(([valor, texto]) => (
                                    <option key={valor} value={valor}>
                                        {texto}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    <Campo
                        id="evento-prioridad"
                        etiqueta="Prioridad"
                        error={form.errors.prioridad}
                    >
                        {(control) => (
                            <NativeSelect {...control} {...campo('prioridad')}>
                                {Object.entries(PRIORIDADES).map(
                                    ([valor, texto]) => (
                                        <option key={valor} value={valor}>
                                            {texto}
                                        </option>
                                    ),
                                )}
                            </NativeSelect>
                        )}
                    </Campo>
                    {creando && (
                        <>
                            <Campo
                                id="evento-fecha"
                                etiqueta="Fecha"
                                error={form.errors.fecha}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        type="date"
                                        min={hoy}
                                        {...campo('fecha')}
                                        required
                                    />
                                )}
                            </Campo>
                            <div className="grid grid-cols-2 gap-3">
                                <Campo
                                    id="evento-inicio"
                                    etiqueta="Hora de inicio"
                                    error={form.errors.hora_inicio}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="time"
                                            {...campo('hora_inicio')}
                                            required
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="evento-fin"
                                    etiqueta="Hora de fin"
                                    opcional
                                    error={form.errors.hora_fin}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            type="time"
                                            {...campo('hora_fin')}
                                        />
                                    )}
                                </Campo>
                            </div>
                        </>
                    )}
                    <Campo
                        id="evento-lugar"
                        etiqueta="Lugar"
                        error={form.errors.lugar}
                        className="sm:col-span-2"
                    >
                        {(control) => (
                            <Input
                                {...control}
                                {...campo('lugar')}
                                required
                                minLength={3}
                                maxLength={200}
                                placeholder="Ej.: Salón comunal, barrio El Prado"
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-responsable"
                        etiqueta="Responsable"
                        opcional
                        error={form.errors.responsable_id}
                    >
                        {(control) => (
                            <NativeSelect
                                {...control}
                                {...campo('responsable_id')}
                            >
                                <option value="">Sin responsable</option>
                                {opciones.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.codigo} · {r.nombre}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    <Campo
                        id="evento-recordatorio"
                        etiqueta="Recordatorio por correo"
                        error={form.errors.recordatorio_minutos}
                    >
                        {(control) => (
                            <NativeSelect
                                {...control}
                                {...campo('recordatorio_minutos')}
                            >
                                {RECORDATORIOS.map((r) => (
                                    <option key={r.valor} value={r.valor}>
                                        {r.texto}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                    <Campo
                        id="evento-solicitante"
                        etiqueta="Quién lo pidió"
                        opcional
                        error={form.errors.solicitante_nombre}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                {...campo('solicitante_nombre')}
                                maxLength={120}
                                autoComplete="off"
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-solicitante-telefono"
                        etiqueta="Teléfono de quien lo pidió"
                        opcional
                        error={form.errors.solicitante_telefono}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="tel"
                                inputMode="tel"
                                {...campo('solicitante_telefono')}
                                autoComplete="off"
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-organizacion"
                        etiqueta="Organización"
                        opcional
                        error={form.errors.solicitante_organizacion}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                {...campo('solicitante_organizacion')}
                                maxLength={120}
                                placeholder="Ej.: JAC El Prado"
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-estimados"
                        etiqueta="Asistentes estimados"
                        opcional
                        error={form.errors.asistentes_estimados}
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={100000}
                                {...campo('asistentes_estimados')}
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-objetivo"
                        etiqueta="Objetivo"
                        opcional
                        error={form.errors.objetivo}
                        className="sm:col-span-2"
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                {...campo('objetivo')}
                                maxLength={500}
                                rows={2}
                            />
                        )}
                    </Campo>
                    <Campo
                        id="evento-nota"
                        etiqueta="Nota"
                        opcional
                        error={form.errors.nota}
                        className="sm:col-span-2"
                    >
                        {(control) => (
                            <Textarea
                                {...control}
                                {...campo('nota')}
                                maxLength={500}
                                rows={2}
                            />
                        )}
                    </Campo>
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

/** Otro usuario cerró o canceló el evento mientras este modal estaba abierto (RF-AGE-05). */
function EstadoCambiado({
    errores,
}: {
    errores: Partial<Record<string, string>>;
}) {
    return <InputError message={errores.estado} className="sm:col-span-2" />;
}

import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/testigos';
import type { CatalogosTestigos, FilaTestigo } from '@/types/testigos';

type Props = {
    testigo: FilaTestigo | null;
    catalogos: CatalogosTestigos;
    onCerrar: () => void;
};

type Datos = {
    nombre_completo: string;
    cedula: string;
    telefono: string;
    correo: string;
    responsabilidad_id: number | null;
    puesto_id: number | null;
    mesas: string;
    observaciones: string;
};

/**
 * Nuevo / editar testigo (RF-TES-04). Los puestos y responsabilidades son los activos más el actual.
 * Un puesto de otro municipio distinto del predeterminado se muestra "{puesto} — {municipio}".
 */
export default function FormTestigo({ testigo, catalogos, onCerrar }: Props) {
    const admin = usePage().props.auth.can.administrar === true;
    const form = useForm<Datos>({
        nombre_completo: testigo?.nombre_completo ?? '',
        cedula: testigo?.cedula ?? '',
        telefono: testigo?.telefono ?? '',
        correo: testigo?.correo ?? '',
        responsabilidad_id: testigo?.responsabilidad_id ?? null,
        puesto_id: testigo?.puesto_id ?? null,
        mesas: testigo?.mesas_texto ?? '',
        observaciones: testigo?.observaciones ?? '',
    });
    const puestos = catalogos.puestos.filter(
        (p) => p.activo || p.id === testigo?.puesto_id,
    );
    const responsabilidades = catalogos.responsabilidades.filter(
        (r) => r.activo || r.id === testigo?.responsabilidad_id,
    );
    const puesto = catalogos.puestos.find((p) => p.id === form.data.puesto_id);
    const id = testigo ? `testigo-${testigo.id}` : 'testigo-nuevo';

    if (!catalogos.puestos.some((p) => p.activo)) {
        return (
            <Modal
                abierto
                onCerrar={onCerrar}
                titulo="Faltan puestos"
                descripcion={
                    admin
                        ? 'Primero cargue los puestos de votación en Listas.'
                        : 'El administrador aún no ha cargado los puestos de votación.'
                }
                acciones={<Button onClick={onCerrar}>Entendido</Button>}
            />
        );
    }

    function guardar(e: FormEvent) {
        e.preventDefault();
        const opciones = { preserveScroll: true, onSuccess: onCerrar };

        if (testigo) {
            form.put(update.url(testigo.id), opciones);
        } else {
            form.post(store.url(), opciones);
        }
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo={testigo ? 'Editar testigo' : 'Nuevo testigo'}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form={`${id}-form`}
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar
                    </Button>
                </>
            }
        >
            <form
                id={`${id}-form`}
                onSubmit={guardar}
                className="grid gap-4 sm:grid-cols-2"
            >
                <Campo
                    id={`${id}-nombre`}
                    etiqueta="Nombre completo"
                    error={form.errors.nombre_completo}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.nombre_completo}
                            onChange={(e) =>
                                form.setData('nombre_completo', e.target.value)
                            }
                            required
                            minLength={5}
                            maxLength={120}
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-cedula`}
                    etiqueta="Cédula"
                    error={form.errors.cedula}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.cedula}
                            onChange={(e) =>
                                form.setData('cedula', e.target.value)
                            }
                            required
                            inputMode="numeric"
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-telefono`}
                    etiqueta="Teléfono"
                    error={form.errors.telefono}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.telefono}
                            onChange={(e) =>
                                form.setData('telefono', e.target.value)
                            }
                            required
                            inputMode="tel"
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-correo`}
                    etiqueta="Correo"
                    opcional
                    error={form.errors.correo}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="email"
                            value={form.data.correo}
                            onChange={(e) =>
                                form.setData('correo', e.target.value)
                            }
                            maxLength={120}
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-responsabilidad`}
                    etiqueta="Responsabilidad asignada"
                    error={form.errors.responsabilidad_id}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <NativeSelect
                            {...control}
                            value={form.data.responsabilidad_id ?? ''}
                            required
                            onChange={(e) =>
                                form.setData(
                                    'responsabilidad_id',
                                    e.target.value === ''
                                        ? null
                                        : Number(e.target.value),
                                )
                            }
                        >
                            <option value="">Seleccione…</option>
                            {responsabilidades.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.nombre}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Campo>
                <Campo
                    id={`${id}-puesto`}
                    etiqueta="Puesto de votación"
                    error={form.errors.puesto_id}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <NativeSelect
                            {...control}
                            value={form.data.puesto_id ?? ''}
                            required
                            onChange={(e) =>
                                form.setData(
                                    'puesto_id',
                                    e.target.value === ''
                                        ? null
                                        : Number(e.target.value),
                                )
                            }
                        >
                            <option value="">Seleccione el puesto…</option>
                            {puestos.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.municipio_id !==
                                        catalogos.municipio_predeterminado &&
                                    p.municipio
                                        ? `${p.nombre} — ${p.municipio}`
                                        : p.nombre}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Campo>
                <Campo
                    id={`${id}-mesas`}
                    etiqueta="Mesa(s) asignada(s)"
                    opcional
                    nota={`Ej.: 3  ·  1, 2  ·  1-4. Déjelo vacío si la función no es de mesa.${puesto?.mesas ? ` Este puesto tiene ${puesto.mesas} mesas.` : ''}`}
                    error={form.errors.mesas}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.mesas}
                            onChange={(e) =>
                                form.setData('mesas', e.target.value)
                            }
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-observaciones`}
                    etiqueta="Observaciones"
                    opcional
                    error={form.errors.observaciones}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <Textarea
                            {...control}
                            value={form.data.observaciones}
                            onChange={(e) =>
                                form.setData('observaciones', e.target.value)
                            }
                            maxLength={300}
                            rows={2}
                        />
                    )}
                </Campo>
            </form>
        </Modal>
    );
}

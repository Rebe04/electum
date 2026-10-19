import { Head, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import CamposReferido from '@/components/referidos/campos-referido';
import ConfirmarDuplicado from '@/components/referidos/confirmar-duplicado';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { useVerificarCedula } from '@/hooks/use-verificar-cedula';
import { store } from '@/routes/referidos';
import type { MunicipioOpcion } from '@/types/listas';
import type { CatalogosRegistrar, DatosReferido } from '@/types/referidos';

type Props = {
    catalogos: CatalogosRegistrar;
    /** Prop diferida: llega después de pintar la página. */
    municipios?: MunicipioOpcion[];
};

type FormRegistrar = DatosReferido & {
    autorizacion_datos: boolean;
    /** Solo lo envía el soporte (RN-20). */
    lider_id: number | null;
};

const tarjeta = 'rounded-tarjeta bg-superficie p-4 shadow-tarjeta';

/**
 * Registrar persona (RF-REF-01…04, RF-REF-10, doc 06 §5.3). Se registra a nombre de quien
 * registra; el soporte, que nunca tiene personas a su nombre, elige el líder responsable (RN-20). Tras guardar, el formulario vuelve a empezar (también el municipio, para no arrastrar
 * el lugar de una persona a la siguiente) y el foco va a Nombre.
 */
export default function RegistrarCreate({ catalogos, municipios }: Props) {
    const { app, auth } = usePage().props;
    const nombre = useRef<HTMLInputElement>(null);
    const verificacion = useVerificarCedula();
    const [duplicado, setDuplicado] = useState<string | null>(null);
    const form = useForm<FormRegistrar>({
        nombre_completo: '',
        cedula: '',
        telefono: '',
        municipio_id: catalogos.municipio_predeterminado,
        puesto_id: null,
        puesto_texto: '',
        mesa: '',
        barrio_id: null,
        barrio_texto: '',
        autorizacion_datos: false,
        lider_id: null,
    });
    const eligeLider = catalogos.lideres.length > 0;

    if (catalogos.barrios.length === 0) {
        return (
            <>
                <Head title="Registrar persona" />
                <div className="mx-auto grid max-w-[720px] gap-4">
                    <h1 className="text-xl font-semibold">Registrar persona</h1>
                    <Alert role="status">
                        <AlertDescription>
                            {auth.user?.rol === 'admin'
                                ? 'Antes de registrar, cargue los barrios/veredas y los puestos de votación en Listas.'
                                : 'El administrador aún no ha cargado los barrios y puestos de votación. Intente más tarde.'}
                        </AlertDescription>
                    </Alert>
                </div>
            </>
        );
    }

    /** Envía; si otro líder ya tiene la cédula y no se confirmó, el servidor pide confirmación. */
    function enviar(confirmado: boolean): Promise<void> {
        return new Promise((terminar) => {
            form.transform((datos) => ({
                ...datos,
                confirmar_duplicado: confirmado,
            }));
            form.post(store.url(), {
                preserveScroll: true,
                onSuccess: () => {
                    form.reset();
                    verificacion.reiniciar();
                    nombre.current?.focus();
                },
                onError: (errores) => {
                    if (errores.confirmar_duplicado) {
                        setDuplicado(errores.confirmar_duplicado);
                    }
                },
                onFinish: () => terminar(),
            });
        });
    }

    function guardar(e: FormEvent) {
        e.preventDefault();
        void enviar(false);
    }

    return (
        <>
            <Head title="Registrar persona" />

            <div className="mx-auto grid max-w-[720px] gap-4">
                <div>
                    <h1 className="text-xl font-semibold">Registrar persona</h1>
                    <p className="text-suave">
                        Todos los campos son obligatorios, excepto la mesa.
                    </p>
                </div>

                <form onSubmit={guardar} className={`${tarjeta} grid gap-4`}>
                    {eligeLider && (
                        <Campo
                            id="registrar-lider"
                            etiqueta="Líder responsable"
                            nota="La persona queda a nombre de este líder."
                            error={form.errors.lider_id}
                        >
                            {(control) => (
                                <NativeSelect
                                    {...control}
                                    value={form.data.lider_id ?? ''}
                                    required
                                    onChange={(e) =>
                                        form.setData(
                                            'lider_id',
                                            e.target.value === ''
                                                ? null
                                                : Number(e.target.value),
                                        )
                                    }
                                >
                                    <option value="">Elija el líder</option>
                                    {catalogos.lideres.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {`${l.codigo} · ${l.nombre}`}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </Campo>
                    )}
                    <CamposReferido
                        id="registrar"
                        datos={form.data}
                        errores={form.errors}
                        onCambiar={(cambios) =>
                            form.setData((datos) => ({ ...datos, ...cambios }))
                        }
                        municipios={municipios}
                        puestos={catalogos.puestos}
                        barrios={catalogos.barrios}
                        registraduriaUrl={app.registraduria_url}
                        verificacion={verificacion}
                        nombreRef={nombre}
                    />

                    {app.autorizacion_datos && (
                        <div className="grid gap-1.5">
                            <div className="flex min-h-11 items-start gap-3">
                                <Checkbox
                                    id="registrar-autorizacion"
                                    className="mt-1"
                                    checked={form.data.autorizacion_datos}
                                    onCheckedChange={(valor) =>
                                        form.setData(
                                            'autorizacion_datos',
                                            valor === true,
                                        )
                                    }
                                    aria-invalid={
                                        form.errors.autorizacion_datos
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        form.errors.autorizacion_datos
                                            ? 'registrar-autorizacion-error'
                                            : undefined
                                    }
                                />
                                <Label
                                    htmlFor="registrar-autorizacion"
                                    className="leading-snug font-normal"
                                >
                                    La persona autorizó el tratamiento de sus
                                    datos personales para fines de la campaña
                                    (Ley 1581 de 2012).
                                </Label>
                            </div>
                            {form.errors.autorizacion_datos && (
                                <p
                                    id="registrar-autorizacion-error"
                                    role="alert"
                                    className="text-sm text-peligro"
                                >
                                    {form.errors.autorizacion_datos}
                                </p>
                            )}
                        </div>
                    )}

                    <Button
                        type="submit"
                        className="w-full sm:w-auto sm:justify-self-end"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Guardar registro
                    </Button>
                </form>
            </div>

            <ConfirmarDuplicado
                mensaje={duplicado}
                onCerrar={() => setDuplicado(null)}
                onConfirmar={() => enviar(true)}
            />
        </>
    );
}

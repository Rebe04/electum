import { useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Kpi from '@/components/kpi';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { num } from '@/lib/formato';
import { plantilla, store } from '@/routes/importacion';
import type { RevisionImportacion } from '@/types/importacion';
import type { LiderOpcion } from '@/types/referidos';

/** Tamaño máximo en la interfaz (RF-IMP-02); el servidor acepta un poco más por la solicitud. */
const MAXIMO_BYTES = 6 * 1024 * 1024;

type Props = {
    onCerrar: () => void;
    /** Supervisores: a nombre de quién se carga (activos de su alcance). Vacía para el líder. */
    lideres: LiderOpcion[];
};

type Datos = {
    archivo: File | null;
    lider_id: number | null;
    duplicados: 'omitir' | 'marcar';
    autorizacion_datos: boolean;
    guardar: boolean;
};

const tabla = 'w-full min-w-max border-collapse text-sm';
const celda = 'border-b border-borde px-2 py-1.5 text-left';

/**
 * Importar referidos desde Excel o CSV (RF-IMP-01…06): el servidor revisa el archivo y devuelve la
 * vista previa; al guardar se envía el mismo archivo otra vez (nada queda guardado entre los dos
 * pasos). Cambiar el archivo o una opción obliga a revisar de nuevo.
 */
export default function ImportarReferidos({ onCerrar, lideres }: Props) {
    const { app, auth } = usePage().props;
    const soporte = auth.user?.soporte === true;
    const form = useForm<Datos>({
        archivo: null,
        // El soporte nunca carga a su nombre (RN-20): elige.
        lider_id: soporte ? null : (auth.user?.id ?? null),
        duplicados: 'omitir',
        autorizacion_datos: false,
        guardar: false,
    });
    const [revision, setRevision] = useState<RevisionImportacion | null>(null);
    const [guardados, setGuardados] = useState<number | null>(null);
    const [pesado, setPesado] = useState(false);

    /** Cualquier cambio obliga a revisar de nuevo. */
    function cambiar(cambios: Partial<Datos>) {
        form.setData((datos) => ({ ...datos, ...cambios }));
        setRevision(null);
    }

    function enviar(guardar: boolean) {
        form.transform((datos) => ({ ...datos, guardar }));
        form.post(store.url(), {
            preserveScroll: true,
            forceFormData: true,
            onFlash: (flash) => {
                const resultado = flash.importacion;

                if (resultado && 'guardados' in resultado) {
                    setGuardados(resultado.guardados);
                } else if (resultado) {
                    setRevision(resultado);
                }
            },
        });
    }

    function revisar(e: FormEvent) {
        e.preventDefault();
        enviar(false);
    }

    if (guardados !== null) {
        return (
            <Modal
                abierto
                onCerrar={onCerrar}
                titulo="Importar referidos desde Excel"
                descripcion={`Listo: se guardaron ${num(guardados)} registros.`}
                acciones={<Button onClick={onCerrar}>Cerrar</Button>}
            />
        );
    }

    const conErrores = revision?.total_errores ?? 0;

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Importar referidos desde Excel"
            descripcion="Descargue la plantilla, llénela con una persona por fila y súbala aquí. Antes de guardar, la app revisa todo y le muestra los errores."
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    {revision ? (
                        <Button
                            onClick={() => enviar(true)}
                            disabled={
                                form.processing || revision.a_guardar === 0
                            }
                        >
                            {form.processing && <Spinner />}
                            {revision.a_guardar === 0
                                ? 'No hay registros para guardar'
                                : `Guardar ${num(revision.a_guardar)} registro(s)`}
                        </Button>
                    ) : (
                        <Button
                            type="submit"
                            form="form-importar"
                            disabled={
                                form.processing || form.data.archivo === null
                            }
                        >
                            {form.processing && <Spinner />}
                            {form.processing
                                ? 'Revisando el archivo…'
                                : 'Revisar archivo'}
                        </Button>
                    )}
                </>
            }
        >
            <form id="form-importar" onSubmit={revisar} className="grid gap-4">
                <a
                    href={plantilla.url()}
                    className="justify-self-start font-semibold text-primario underline-offset-4 hover:underline"
                >
                    ⬇ Descargar plantilla de Excel
                </a>

                {lideres.length > 0 && (
                    <Campo
                        id="importar-lider"
                        etiqueta="Cargar a nombre de"
                        error={form.errors.lider_id}
                    >
                        {(control) => (
                            <NativeSelect
                                {...control}
                                value={form.data.lider_id ?? ''}
                                required
                                onChange={(e) =>
                                    cambiar({
                                        lider_id:
                                            e.target.value === ''
                                                ? null
                                                : Number(e.target.value),
                                    })
                                }
                            >
                                {soporte && (
                                    <option value="">Elija el líder</option>
                                )}
                                {lideres.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {`${l.codigo} · ${l.nombre}`}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                )}

                <Campo
                    id="importar-archivo"
                    etiqueta="Archivo (.xlsx o .csv)"
                    error={
                        pesado
                            ? 'El archivo pesa más de 6 MB. Divídalo en varios.'
                            : form.errors.archivo
                    }
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="file"
                            accept=".xlsx,.csv,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            onChange={(e) => {
                                const archivo = e.target.files?.[0] ?? null;
                                const grande =
                                    archivo !== null &&
                                    archivo.size > MAXIMO_BYTES;

                                setPesado(grande);
                                cambiar({ archivo: grande ? null : archivo });

                                if (grande) {
                                    e.target.value = '';
                                }
                            }}
                        />
                    )}
                </Campo>

                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-semibold">
                        Si alguien ya está registrado por otro líder
                    </legend>
                    {(
                        [
                            ['omitir', 'No cargarlo'],
                            ['marcar', 'Cargarlo marcado como duplicado'],
                        ] as const
                    ).map(([valor, texto]) => (
                        <div
                            key={valor}
                            className="flex min-h-11 items-center gap-3"
                        >
                            <input
                                id={`importar-duplicados-${valor}`}
                                type="radio"
                                name="duplicados"
                                value={valor}
                                checked={form.data.duplicados === valor}
                                onChange={() => cambiar({ duplicados: valor })}
                                className="size-5 accent-primario"
                            />
                            <Label
                                htmlFor={`importar-duplicados-${valor}`}
                                className="font-normal"
                            >
                                {texto}
                            </Label>
                        </div>
                    ))}
                </fieldset>

                {app.autorizacion_datos && (
                    <div className="grid gap-1.5">
                        <div className="flex min-h-11 items-start gap-3">
                            <Checkbox
                                id="importar-autorizacion"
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
                                        ? 'importar-autorizacion-error'
                                        : undefined
                                }
                            />
                            <Label
                                htmlFor="importar-autorizacion"
                                className="leading-snug font-normal"
                            >
                                Las personas del archivo autorizaron el
                                tratamiento de sus datos (Ley 1581 de 2012).
                            </Label>
                        </div>
                        {form.errors.autorizacion_datos && (
                            <p
                                id="importar-autorizacion-error"
                                role="alert"
                                className="text-sm text-peligro"
                            >
                                {form.errors.autorizacion_datos}
                            </p>
                        )}
                    </div>
                )}
            </form>

            {revision && (
                <section
                    aria-label="Resultado de la revisión"
                    className="mt-4 grid gap-4"
                >
                    <div className="grid grid-cols-2 gap-3">
                        <Kpi
                            valor={revision.total}
                            texto="filas en el archivo"
                        />
                        <Kpi valor={revision.nuevos} texto="nuevos" />
                        <Kpi
                            valor={revision.duplicados}
                            texto="ya están con otro líder"
                            alerta={revision.duplicados > 0}
                        />
                        <Kpi
                            valor={conErrores}
                            texto="con errores"
                            alerta={conErrores > 0}
                        />
                    </div>

                    {revision.ya_registrados > 0 && (
                        <p className="text-sm text-suave">
                            {`${num(revision.ya_registrados)} persona(s) ya estaban registradas por este mismo líder y no se repetirán.`}
                        </p>
                    )}
                    {revision.duplicados > 0 && (
                        <p className="text-sm text-suave">
                            {form.data.duplicados === 'marcar'
                                ? `${num(revision.duplicados)} persona(s) ya están con otro líder: se cargarán marcadas como duplicado.`
                                : `${num(revision.duplicados)} persona(s) ya están con otro líder y no se cargarán.`}
                        </p>
                    )}

                    {conErrores > 0 && (
                        <div className="grid gap-2">
                            <h3 className="font-semibold">
                                {`Filas con errores${conErrores > revision.errores.length ? ` (primeras ${num(revision.errores.length)})` : ''}: corríjalas en el Excel y vuelva a revisar`}
                            </h3>
                            <div className="max-h-64 overflow-auto">
                                <table className={tabla}>
                                    <thead>
                                        <tr>
                                            <th scope="col" className={celda}>
                                                Fila
                                            </th>
                                            <th scope="col" className={celda}>
                                                Cédula
                                            </th>
                                            <th scope="col" className={celda}>
                                                Nombre
                                            </th>
                                            <th scope="col" className={celda}>
                                                Motivo
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {revision.errores.map((error) => (
                                            <tr key={error.fila}>
                                                <td className={celda}>
                                                    {error.fila}
                                                </td>
                                                <td className={celda}>
                                                    {error.cedula}
                                                </td>
                                                <td className={celda}>
                                                    {error.nombre}
                                                </td>
                                                <td className={celda}>
                                                    {error.mensaje}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {revision.muestra.length > 0 && (
                        <div className="grid gap-2">
                            <h3 className="font-semibold">
                                Muestra de lo que se va a cargar
                            </h3>
                            <div
                                className="overflow-x-auto"
                                role="region"
                                aria-label="Muestra de lo que se va a cargar"
                                tabIndex={0}
                            >
                                <table className={tabla}>
                                    <thead>
                                        <tr>
                                            {[
                                                'Fila',
                                                'Nombre',
                                                'Cédula',
                                                'Municipio',
                                                'Puesto',
                                                'Mesa',
                                                'Barrio',
                                            ].map((t) => (
                                                <th
                                                    key={t}
                                                    scope="col"
                                                    className={celda}
                                                >
                                                    {t}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {revision.muestra.map((f) => (
                                            <tr key={f.fila}>
                                                <td className={celda}>
                                                    {f.fila}
                                                </td>
                                                <td className={celda}>
                                                    {f.nombre}
                                                </td>
                                                <td className={celda}>
                                                    {f.cedula}
                                                </td>
                                                <td className={celda}>
                                                    {f.municipio}
                                                </td>
                                                <td className={celda}>
                                                    {f.puesto}
                                                </td>
                                                <td className={celda}>
                                                    {f.mesa ?? ''}
                                                </td>
                                                <td className={celda}>
                                                    {f.barrio}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}
                </section>
            )}
        </Modal>
    );
}

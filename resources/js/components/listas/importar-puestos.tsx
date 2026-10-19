import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Kpi from '@/components/kpi';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { num } from '@/lib/formato';
import { importar, plantilla } from '@/routes/puestos';
import type { PuestosGuardados, RevisionPuestos } from '@/types/listas';

/** Tamaño máximo en la interfaz (RF-IMP-02); el servidor acepta un poco más por la solicitud. */
const MAXIMO_BYTES = 6 * 1024 * 1024;

type Props = { onCerrar: () => void };

type Datos = { archivo: File | null; guardar: boolean };

const tabla = 'w-full min-w-max border-collapse text-sm';
const celda = 'border-b border-borde px-2 py-1.5 text-left';
const mesas = (n: number | null) => (n === null ? '—' : num(n));

/** Tabla con desplazamiento propio y su título. */
function Tabla({
    titulo,
    columnas,
    filas,
}: {
    titulo: string;
    columnas: string[];
    filas: { clave: number; celdas: (string | number)[] }[];
}) {
    return (
        <div className="grid gap-2">
            <h3 className="font-semibold">{titulo}</h3>
            <div
                className="max-h-64 overflow-auto"
                role="region"
                aria-label={titulo}
                tabIndex={0}
            >
                <table className={tabla}>
                    <thead>
                        <tr>
                            {columnas.map((c) => (
                                <th key={c} scope="col" className={celda}>
                                    {c}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {filas.map((f) => (
                            <tr key={f.clave}>
                                {f.celdas.map((c, i) => (
                                    <td key={i} className={celda}>
                                        {c}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

/**
 * Cargar puestos desde Excel o CSV (RF-LIS-08): el servidor revisa el archivo y devuelve la vista
 * previa; al guardar se envía el mismo archivo otra vez (nada queda guardado entre los dos pasos).
 * Cambiar el archivo obliga a revisar de nuevo.
 */
export default function ImportarPuestos({ onCerrar }: Props) {
    const form = useForm<Datos>({ archivo: null, guardar: false });
    const [revision, setRevision] = useState<RevisionPuestos | null>(null);
    const [guardados, setGuardados] = useState<PuestosGuardados | null>(null);
    const [pesado, setPesado] = useState(false);

    function enviar(guardar: boolean) {
        form.transform((datos) => ({ ...datos, guardar }));
        form.post(importar.url(), {
            preserveScroll: true,
            forceFormData: true,
            onFlash: (flash) => {
                const resultado = flash.importacion_puestos;

                if (resultado && 'creados' in resultado) {
                    setGuardados(resultado);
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
                titulo="Cargar puestos desde Excel"
                descripcion={`Listo: ${num(guardados.creados)} puesto(s) nuevo(s) y ${num(guardados.actualizados)} con mesas actualizadas.`}
                acciones={<Button onClick={onCerrar}>Cerrar</Button>}
            />
        );
    }

    const conErrores = revision?.total_errores ?? 0;

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            amplio
            titulo="Cargar puestos desde Excel"
            descripcion="Use la plantilla o su propio archivo con las columnas Departamento, Municipio, Puesto de votación y Número de mesas. Antes de guardar, la app revisa todo y le muestra los errores."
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
                                ? 'No hay cambios para guardar'
                                : `Guardar ${num(revision.a_guardar)} cambio(s)`}
                        </Button>
                    ) : (
                        <Button
                            type="submit"
                            form="form-importar-puestos"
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
            <form
                id="form-importar-puestos"
                onSubmit={revisar}
                className="grid gap-4"
            >
                <a
                    href={plantilla.url()}
                    className="justify-self-start font-semibold text-primario underline-offset-4 hover:underline"
                >
                    ⬇ Descargar plantilla de Excel
                </a>

                <Campo
                    id="importar-puestos-archivo"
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
                                form.setData(
                                    'archivo',
                                    grande ? null : archivo,
                                );
                                setRevision(null);

                                if (grande) {
                                    e.target.value = '';
                                }
                            }}
                        />
                    )}
                </Campo>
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
                        <Kpi valor={revision.nuevos} texto="puestos nuevos" />
                        <Kpi
                            valor={revision.actualizar}
                            texto="mesas a actualizar"
                        />
                        <Kpi
                            valor={conErrores}
                            texto="con errores"
                            alerta={conErrores > 0}
                        />
                    </div>

                    {revision.sin_cambios > 0 && (
                        <p className="text-sm text-suave">
                            {`${num(revision.sin_cambios)} puesto(s) ya estaban cargados y no cambian.`}
                        </p>
                    )}

                    {conErrores > 0 && (
                        <Tabla
                            titulo={`Filas con errores${conErrores > revision.errores.length ? ` (primeras ${num(revision.errores.length)})` : ''}: corríjalas en el Excel y vuelva a revisar`}
                            columnas={['Fila', 'Municipio', 'Puesto', 'Motivo']}
                            filas={revision.errores.map((e) => ({
                                clave: e.fila,
                                celdas: [
                                    e.fila,
                                    e.municipio,
                                    e.puesto,
                                    e.mensaje,
                                ],
                            }))}
                        />
                    )}

                    {revision.lista_nuevos.length > 0 && (
                        <Tabla
                            titulo="Puestos nuevos"
                            columnas={['Fila', 'Puesto', 'Municipio', 'Mesas']}
                            filas={revision.lista_nuevos.map((p) => ({
                                clave: p.fila,
                                celdas: [
                                    p.fila,
                                    p.puesto,
                                    p.municipio,
                                    mesas(p.mesas),
                                ],
                            }))}
                        />
                    )}

                    {revision.lista_actualizar.length > 0 && (
                        <Tabla
                            titulo="Mesas que cambian"
                            columnas={[
                                'Fila',
                                'Puesto',
                                'Municipio',
                                'Antes',
                                'Después',
                            ]}
                            filas={revision.lista_actualizar.map((p) => ({
                                clave: p.fila,
                                celdas: [
                                    p.fila,
                                    p.puesto,
                                    p.municipio,
                                    mesas(p.antes),
                                    mesas(p.despues),
                                ],
                            }))}
                        />
                    )}
                </section>
            )}
        </Modal>
    );
}

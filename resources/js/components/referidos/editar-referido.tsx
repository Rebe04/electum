import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import CamposReferido from '@/components/referidos/campos-referido';
import ConfirmarDuplicado from '@/components/referidos/confirmar-duplicado';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { useVerificarCedula } from '@/hooks/use-verificar-cedula';
import { update } from '@/routes/referidos';
import type { MunicipioOpcion } from '@/types/listas';
import type {
    BarrioOpcion,
    DatosReferido,
    FilaReferido,
    LiderOpcion,
    PuestoOpcion,
} from '@/types/referidos';

type Props = {
    fila: FilaReferido;
    /** Lista completa; `undefined` mientras llega (recarga parcial). */
    municipios: MunicipioOpcion[] | undefined;
    puestos: PuestoOpcion[];
    barrios: BarrioOpcion[];
    /** Líderes del alcance: solo los supervisores reasignan (vacío para el líder). */
    lideres: LiderOpcion[];
    /** Usuario actual: puede quedarse con la persona aunque sea admin. */
    quien: number;
    registraduriaUrl: string;
    onCerrar: () => void;
};

type FormEditar = DatosReferido & { lider_id: number | null };

/**
 * Editar un registro (RF-REF-06): los mismos campos de Registrar, la cédula se verifica contra el
 * líder del registro y, para admin y coordinador, "Líder responsable". En el selector no salen
 * los inactivos ni los administradores, salvo el líder actual y quien edita.
 */
export default function EditarReferido({
    fila,
    municipios,
    puestos,
    barrios,
    lideres,
    quien,
    registraduriaUrl,
    onCerrar,
}: Props) {
    const verificacion = useVerificarCedula(fila.id);
    const [duplicado, setDuplicado] = useState<string | null>(null);
    const form = useForm<FormEditar>({
        nombre_completo: fila.nombre_completo,
        cedula: fila.cedula,
        telefono: fila.telefono,
        municipio_id: fila.municipio_id,
        puesto_id: fila.puesto_id,
        puesto_texto: fila.puesto_texto ?? '',
        mesa: fila.mesa ?? '',
        barrio_id: fila.barrio_id,
        barrio_texto: fila.barrio_texto ?? '',
        lider_id: fila.lider?.id ?? null,
    });
    const reasigna = lideres.length > 0;
    const opciones = lideres.filter(
        (l) =>
            l.id === fila.lider?.id ||
            l.id === quien ||
            (l.activo && l.rol !== 'admin'),
    );
    // El líder actual puede no venir en el catálogo (el soporte está oculto, RN-20): se muestra igual.
    const actual = fila.lider;
    const conActual =
        actual && !opciones.some((l) => l.id === actual.id)
            ? [{ ...actual, rol: 'admin' as const, activo: true }, ...opciones]
            : opciones;
    const id = `editar-referido-${fila.id}`;

    function enviar(confirmado: boolean): Promise<void> {
        return new Promise((terminar) => {
            form.transform((datos) => ({
                ...datos,
                confirmar_duplicado: confirmado,
            }));
            form.put(update.url(fila.id), {
                preserveScroll: true,
                onSuccess: onCerrar,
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

    const errorEstado = (form.errors as Record<string, string | undefined>)
        .estado;

    return (
        <>
            <Modal
                abierto
                amplio
                onCerrar={onCerrar}
                titulo="Editar registro"
                acciones={
                    <>
                        <Button variant="outline" onClick={onCerrar}>
                            Cancelar
                        </Button>
                        <Button
                            type="submit"
                            form={id}
                            disabled={form.processing}
                        >
                            {form.processing && <Spinner />}
                            Guardar cambios
                        </Button>
                    </>
                }
            >
                <form id={id} onSubmit={guardar} className="grid gap-4">
                    {errorEstado && (
                        <Alert variant="destructive" role="alert">
                            <AlertDescription>{errorEstado}</AlertDescription>
                        </Alert>
                    )}
                    <CamposReferido
                        id={id}
                        registroId={fila.id}
                        datos={form.data}
                        errores={form.errors}
                        onCambiar={(cambios) =>
                            form.setData((datos) => ({ ...datos, ...cambios }))
                        }
                        municipios={municipios}
                        puestos={puestos}
                        barrios={barrios}
                        registraduriaUrl={registraduriaUrl}
                        verificacion={verificacion}
                        actuales={{
                            puesto_id: fila.puesto_id,
                            barrio_id: fila.barrio_id,
                        }}
                        textoPropio={
                            fila.lider?.id === quien
                                ? undefined
                                : '✕ El líder de este registro ya tiene registrada esta cédula.'
                        }
                    />
                    {reasigna && (
                        <Campo
                            id={`${id}-lider`}
                            etiqueta="Líder responsable"
                            nota="Cambie el líder para reasignar esta persona."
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
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {conActual.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {`${l.codigo} · ${l.nombre}${l.activo ? '' : ' (inactivo)'}`}
                                        </option>
                                    ))}
                                </NativeSelect>
                            )}
                        </Campo>
                    )}
                </form>
            </Modal>
            <ConfirmarDuplicado
                mensaje={duplicado}
                onCerrar={() => setDuplicado(null)}
                onConfirmar={() => enviar(true)}
            />
        </>
    );
}

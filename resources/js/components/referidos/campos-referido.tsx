import type { Ref } from 'react';
import Campo from '@/components/campo';
import BotonRegistraduria from '@/components/referidos/boton-registraduria';
import EstadoCedula from '@/components/referidos/estado-cedula';
import SelectorLugar from '@/components/referidos/selector-lugar';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { useVerificarCedula } from '@/hooks/use-verificar-cedula';
import type { MunicipioOpcion } from '@/types/listas';
import type {
    BarrioOpcion,
    DatosReferido,
    PuestoOpcion,
} from '@/types/referidos';

type Props = {
    id: string;
    datos: DatosReferido;
    errores: Partial<Record<keyof DatosReferido, string>>;
    onCambiar: (cambios: Partial<DatosReferido>) => void;
    municipios: MunicipioOpcion[] | undefined;
    puestos: PuestoOpcion[];
    barrios: BarrioOpcion[];
    registraduriaUrl: string;
    verificacion: ReturnType<typeof useVerificarCedula>;
    nombreRef?: Ref<HTMLInputElement>;
    /** Puesto y barrio guardados del registro que se edita: se ofrecen aunque estén inactivos. */
    actuales?: { puesto_id: number | null; barrio_id: number | null };
    /** Texto para la cédula que ya tiene el líder del registro (ver EstadoCedula). */
    textoPropio?: string;
};

/**
 * Datos de la persona (RF-REF-01, RF-REF-02), en el orden de doc 06 §5.3. Los usan Registrar y
 * el modal de edición de Registros.
 */
export default function CamposReferido({
    id,
    datos,
    errores,
    onCambiar,
    municipios,
    puestos,
    barrios,
    registraduriaUrl,
    verificacion,
    nombreRef,
    actuales,
    textoPropio,
}: Props) {
    const barriosVisibles = barrios.filter(
        (b) => b.activo !== false || b.id === actuales?.barrio_id,
    );

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <Campo
                id={`${id}-nombre`}
                etiqueta="Nombre completo"
                error={errores.nombre_completo}
                className="sm:col-span-2"
            >
                {(control) => (
                    <Input
                        {...control}
                        ref={nombreRef}
                        value={datos.nombre_completo}
                        onChange={(e) =>
                            onCambiar({ nombre_completo: e.target.value })
                        }
                        required
                        minLength={5}
                        maxLength={120}
                        autoCapitalize="words"
                        autoComplete="off"
                    />
                )}
            </Campo>
            <div className="grid content-start gap-1.5">
                <Campo
                    id={`${id}-cedula`}
                    etiqueta="Cédula"
                    error={errores.cedula}
                >
                    {(control) => (
                        <Input
                            {...control}
                            aria-describedby={[
                                control['aria-describedby'],
                                `${id}-cedula-estado`,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            value={datos.cedula}
                            onChange={(e) => {
                                verificacion.limpiar();
                                onCambiar({ cedula: e.target.value });
                            }}
                            onBlur={(e) =>
                                void verificacion.verificar(e.target.value)
                            }
                            required
                            inputMode="numeric"
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <EstadoCedula
                    id={`${id}-cedula-estado`}
                    estado={verificacion.estado}
                    textoPropio={textoPropio}
                />
            </div>
            <Campo
                id={`${id}-telefono`}
                etiqueta="Teléfono"
                error={errores.telefono}
                className="content-start"
            >
                {(control) => (
                    <Input
                        {...control}
                        type="tel"
                        inputMode="tel"
                        value={datos.telefono}
                        onChange={(e) =>
                            onCambiar({ telefono: e.target.value })
                        }
                        required
                        autoComplete="off"
                    />
                )}
            </Campo>
            <div className="grid gap-4 sm:col-span-2">
                <SelectorLugar
                    id={`${id}-lugar`}
                    municipios={municipios}
                    puestos={puestos}
                    valor={{
                        municipio_id: datos.municipio_id,
                        puesto_id: datos.puesto_id,
                        puesto_texto: datos.puesto_texto,
                    }}
                    onCambiar={onCambiar}
                    errores={errores}
                    puestoActual={actuales?.puesto_id}
                />
            </div>
            {registraduriaUrl !== '' && (
                <BotonRegistraduria
                    id={`${id}-registraduria`}
                    url={registraduriaUrl}
                    cedula={datos.cedula}
                />
            )}
            <Campo
                id={`${id}-mesa`}
                etiqueta="Mesa"
                opcional
                nota="Si la persona no la sabe, déjela en blanco y complétela después."
                error={errores.mesa}
                className="content-start"
            >
                {(control) => (
                    <Input
                        {...control}
                        value={datos.mesa}
                        onChange={(e) => onCambiar({ mesa: e.target.value })}
                        inputMode="numeric"
                        maxLength={10}
                        autoComplete="off"
                    />
                )}
            </Campo>
            <Campo
                id={`${id}-barrio`}
                etiqueta="Barrio o vereda"
                error={errores.barrio_id}
                className="content-start"
            >
                {(control) => (
                    <NativeSelect
                        {...control}
                        value={datos.barrio_id ?? ''}
                        required
                        onChange={(e) =>
                            onCambiar({
                                barrio_id:
                                    e.target.value === ''
                                        ? null
                                        : Number(e.target.value),
                            })
                        }
                    >
                        <option value="">Seleccione el barrio o vereda…</option>
                        {barriosVisibles.map((b) => (
                            <option key={b.id} value={b.id}>
                                {b.activo === false
                                    ? `${b.nombre} (inactivo)`
                                    : b.nombre}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </Campo>
        </div>
    );
}

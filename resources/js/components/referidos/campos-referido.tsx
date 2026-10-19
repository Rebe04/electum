import { useEffect } from 'react';
import type { Ref } from 'react';
import Campo from '@/components/campo';
import BotonRegistraduria from '@/components/referidos/boton-registraduria';
import EstadoCedula from '@/components/referidos/estado-cedula';
import SelectorBarrio from '@/components/referidos/selector-barrio';
import SelectorLugar from '@/components/referidos/selector-lugar';
import { Input } from '@/components/ui/input';
import type { useVerificarCedula } from '@/hooks/use-verificar-cedula';
import { useVerificarTelefono } from '@/hooks/use-verificar-telefono';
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
    /** Registro que se edita: no cuenta para el teléfono repetido (RF-REF-12). */
    registroId?: number;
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
    registroId,
}: Props) {
    const telefono = useVerificarTelefono(registroId);
    const { limpiar: limpiarTelefono } = telefono;

    // Tras guardar, el formulario queda vacío: el aviso del teléfono anterior ya no aplica.
    useEffect(() => {
        if (datos.telefono === '') {
            limpiarTelefono();
        }
    }, [datos.telefono, limpiarTelefono]);

    const barrioActual =
        barrios.find((b) => b.id === actuales?.barrio_id) ?? null;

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
                                // El aviso del teléfono dependía de la cédula escrita (RF-REF-12).
                                limpiarTelefono();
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
            <div className="grid content-start gap-1.5">
                <Campo
                    id={`${id}-telefono`}
                    etiqueta="Teléfono"
                    error={errores.telefono}
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="tel"
                            inputMode="tel"
                            value={datos.telefono}
                            aria-describedby={[
                                control['aria-describedby'],
                                `${id}-telefono-estado`,
                            ]
                                .filter(Boolean)
                                .join(' ')}
                            onChange={(e) => {
                                telefono.limpiar();
                                onCambiar({ telefono: e.target.value });
                            }}
                            onBlur={(e) =>
                                void telefono.verificar(
                                    e.target.value,
                                    datos.cedula,
                                )
                            }
                            required
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <p
                    id={`${id}-telefono-estado`}
                    aria-live="polite"
                    className="text-sm font-medium text-alerta"
                >
                    {telefono.repetido &&
                        '⚠ Este teléfono ya está registrado con otra persona. Puede continuar.'}
                </p>
            </div>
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
                    // El barrio es del municipio de votación: al cambiar de municipio se borra.
                    onCambiar={(lugar) =>
                        onCambiar(
                            lugar.municipio_id === datos.municipio_id
                                ? lugar
                                : {
                                      ...lugar,
                                      barrio_id: null,
                                      barrio_texto: '',
                                  },
                        )
                    }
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
            <SelectorBarrio
                id={`${id}-barrio`}
                barrios={barrios}
                municipioId={datos.municipio_id}
                valor={{
                    barrio_id: datos.barrio_id,
                    barrio_texto: datos.barrio_texto,
                }}
                onCambiar={onCambiar}
                errores={errores}
                actual={barrioActual}
            />
        </div>
    );
}

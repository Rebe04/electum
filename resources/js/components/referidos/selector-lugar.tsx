import { useMemo } from 'react';
import Campo from '@/components/campo';
import SelectorMunicipio from '@/components/selector-municipio';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { MunicipioOpcion } from '@/types/listas';
import type { Lugar, PuestoOpcion } from '@/types/referidos';

type Props = {
    id: string;
    /** `undefined` mientras llega la prop diferida. */
    municipios: MunicipioOpcion[] | undefined;
    puestos: PuestoOpcion[];
    valor: Lugar;
    onCambiar: (lugar: Lugar) => void;
    errores: Partial<Record<keyof Lugar, string>>;
    /** Puesto guardado del registro que se edita: se ofrece aunque esté inactivo. */
    puestoActual?: number | null;
};

/**
 * Lugar de votación (RF-REF-02): Departamento → Municipio → Puesto. Con puestos activos en el
 * municipio se elige de la lista; si no tiene, se escribe el nombre. Al cambiar de municipio se
 * borra el puesto.
 */
export default function SelectorLugar({
    id,
    municipios,
    puestos,
    valor,
    onCambiar,
    errores,
    puestoActual = null,
}: Props) {
    const delMunicipio = useMemo(
        () =>
            puestos.filter(
                (p) =>
                    p.municipio_id === valor.municipio_id &&
                    (p.activo !== false || p.id === puestoActual),
            ),
        [puestos, valor.municipio_id, puestoActual],
    );
    const sinMunicipio = valor.municipio_id === null;
    const escribirPuesto = !sinMunicipio && delMunicipio.length === 0;

    return (
        <>
            <SelectorMunicipio
                id={id}
                municipios={municipios ?? []}
                cargando={municipios === undefined}
                valor={valor.municipio_id}
                etiqueta="Municipio donde tiene inscrita la cédula"
                error={errores.municipio_id}
                onCambiar={(municipio) =>
                    onCambiar({
                        municipio_id: municipio,
                        puesto_id: null,
                        puesto_texto: '',
                    })
                }
            />
            {escribirPuesto ? (
                <Campo
                    id={`${id}-puesto`}
                    etiqueta="Puesto de votación"
                    nota="Este municipio no tiene puestos cargados: escriba el nombre del puesto."
                    error={errores.puesto_texto}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={valor.puesto_texto}
                            onChange={(e) =>
                                onCambiar({
                                    ...valor,
                                    puesto_texto: e.target.value,
                                })
                            }
                            placeholder="Escriba el nombre del puesto"
                            required
                            minLength={3}
                            maxLength={120}
                            autoComplete="off"
                        />
                    )}
                </Campo>
            ) : (
                <Campo
                    id={`${id}-puesto`}
                    etiqueta="Puesto de votación"
                    error={errores.puesto_id}
                >
                    {(control) => (
                        <NativeSelect
                            {...control}
                            value={valor.puesto_id ?? ''}
                            disabled={sinMunicipio}
                            required
                            onChange={(e) =>
                                onCambiar({
                                    ...valor,
                                    puesto_id:
                                        e.target.value === ''
                                            ? null
                                            : Number(e.target.value),
                                    puesto_texto: '',
                                })
                            }
                        >
                            <option value="">
                                {sinMunicipio
                                    ? 'Primero elija el municipio'
                                    : 'Seleccione el puesto…'}
                            </option>
                            {delMunicipio.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.activo === false
                                        ? `${p.nombre} (inactivo)`
                                        : p.nombre}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Campo>
            )}
        </>
    );
}

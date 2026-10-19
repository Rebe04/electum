import { useMemo } from 'react';
import Campo from '@/components/campo';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import type { BarrioOpcion, UbicacionBarrio } from '@/types/referidos';

type Props = {
    id: string;
    barrios: BarrioOpcion[];
    /** Municipio de votación elegido; sin él, el campo queda deshabilitado. */
    municipioId: number | null;
    valor: UbicacionBarrio;
    onCambiar: (cambios: UbicacionBarrio) => void;
    errores: Partial<Record<keyof UbicacionBarrio, string>>;
    /**
     * Barrio guardado del registro o la ficha que se edita: se ofrece aunque esté inactivo o sea de
     * otro municipio (los barrios de antes de que fueran por municipio quedaron todos en el de la
     * campaña). Si no está en `barrios`, se agrega con este nombre.
     */
    actual?: { id: number; nombre: string } | null;
};

/**
 * Barrio o vereda (RF-REF-02), como el puesto: con barrios activos en el municipio de votación se
 * elige de la lista; si no tiene, se escribe el nombre. Quien lo usa lo borra al cambiar de
 * municipio.
 */
export default function SelectorBarrio({
    id,
    barrios,
    municipioId,
    valor,
    onCambiar,
    errores,
    actual = null,
}: Props) {
    const delMunicipio = useMemo(() => {
        const lista = barrios.filter(
            (b) =>
                b.id === actual?.id ||
                (b.municipio_id === municipioId && b.activo !== false),
        );

        return actual && !lista.some((b) => b.id === actual.id)
            ? [...lista, { ...actual, municipio_id: municipioId ?? 0 }]
            : lista;
    }, [barrios, municipioId, actual]);
    const sinMunicipio = municipioId === null;
    const conLista =
        delMunicipio.some((b) => b.id !== actual?.id) ||
        (actual !== null && valor.barrio_id === actual.id);

    if (!sinMunicipio && !conLista) {
        return (
            <Campo
                id={id}
                etiqueta="Barrio o vereda"
                nota="Este municipio no tiene barrios cargados: escriba el nombre del barrio o vereda."
                error={errores.barrio_texto}
                className="content-start"
            >
                {(control) => (
                    <Input
                        {...control}
                        value={valor.barrio_texto}
                        onChange={(e) =>
                            onCambiar({
                                barrio_id: null,
                                barrio_texto: e.target.value,
                            })
                        }
                        placeholder="Escriba el barrio o vereda"
                        required
                        minLength={3}
                        maxLength={100}
                        autoComplete="off"
                    />
                )}
            </Campo>
        );
    }

    return (
        <Campo
            id={id}
            etiqueta="Barrio o vereda"
            error={errores.barrio_id}
            className="content-start"
        >
            {(control) => (
                <NativeSelect
                    {...control}
                    value={valor.barrio_id ?? ''}
                    disabled={sinMunicipio}
                    required
                    onChange={(e) =>
                        onCambiar({
                            barrio_id:
                                e.target.value === ''
                                    ? null
                                    : Number(e.target.value),
                            barrio_texto: '',
                        })
                    }
                >
                    <option value="">
                        {sinMunicipio
                            ? 'Primero elija el municipio'
                            : 'Seleccione el barrio o vereda…'}
                    </option>
                    {delMunicipio.map((b) => (
                        <option key={b.id} value={b.id}>
                            {b.activo === false
                                ? `${b.nombre} (inactivo)`
                                : b.nombre}
                        </option>
                    ))}
                </NativeSelect>
            )}
        </Campo>
    );
}

import { useMemo, useState } from 'react';
import Campo from '@/components/campo';
import { NativeSelect } from '@/components/ui/native-select';
import type { MunicipioOpcion } from '@/types/listas';

type Props = {
    id: string;
    municipios: MunicipioOpcion[];
    valor: number | null;
    onCambiar: (municipio: number | null) => void;
    error?: string;
};

const porNombre = (a: string, b: string) => a.localeCompare(b, 'es');

/**
 * Departamento → Municipio (doc 06 §4, parte de `SelectorLugar`). Envía `municipio_id` con un
 * campo oculto, así sirve dentro de un `<Form>` de Inertia.
 */
export default function SelectorMunicipio({
    id,
    municipios,
    valor,
    onCambiar,
    error,
}: Props) {
    const [departamento, setDepartamento] = useState(
        () => municipios.find((m) => m.id === valor)?.departamento ?? '',
    );

    const departamentos = useMemo(
        () =>
            [...new Set(municipios.map((m) => m.departamento))].sort(porNombre),
        [municipios],
    );
    const delDepartamento = useMemo(
        () =>
            municipios
                .filter((m) => m.departamento === departamento)
                .sort((a, b) => porNombre(a.nombre, b.nombre)),
        [municipios, departamento],
    );

    return (
        <div className="grid gap-3 sm:grid-cols-2">
            <Campo id={`${id}-departamento`} etiqueta="Departamento">
                {(control) => (
                    <NativeSelect
                        {...control}
                        value={departamento}
                        onChange={(e) => {
                            setDepartamento(e.target.value);
                            onCambiar(null);
                        }}
                    >
                        <option value="">Seleccione el departamento…</option>
                        {departamentos.map((d) => (
                            <option key={d} value={d}>
                                {d}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </Campo>
            <Campo id={`${id}-municipio`} etiqueta="Municipio" error={error}>
                {(control) => (
                    <NativeSelect
                        {...control}
                        value={valor ?? ''}
                        disabled={departamento === ''}
                        required
                        onChange={(e) =>
                            onCambiar(
                                e.target.value === ''
                                    ? null
                                    : Number(e.target.value),
                            )
                        }
                    >
                        <option value="">Seleccione el municipio…</option>
                        {delDepartamento.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.nombre}
                            </option>
                        ))}
                    </NativeSelect>
                )}
            </Campo>
            <input type="hidden" name="municipio_id" value={valor ?? ''} />
        </div>
    );
}

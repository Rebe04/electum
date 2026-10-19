import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { CatalogosRegistros } from '@/types/referidos';

/** Filtros de lugar y equipo que comparten Registros e Informes (RF-REF-05, RF-INF-01). */
export type FiltrosLugarEquipo = {
    municipio: number | null;
    puesto: number | null;
    barrio: number | null;
    lider: number | null;
    coordinador: number | null;
};

type Props = {
    filtros: FiltrosLugarEquipo;
    catalogos: CatalogosRegistros;
    /** Admin y coordinador: filtro de líder. */
    supervisor: boolean;
    /** Solo el admin: filtro de coordinador. */
    admin: boolean;
    onCambiar: (cambios: Partial<FiltrosLugarEquipo>) => void;
};

const numero = (valor: string): number | null =>
    valor === '' ? null : Number(valor);

/**
 * Municipio, puesto y barrio (solo los del municipio elegido) y, según el rol, líder y coordinador.
 * Al cambiar el municipio se sueltan el puesto y el barrio si no son de ese municipio. Sin
 * municipio, un barrio cuyo nombre se repite en otro municipio lleva el nombre de su municipio.
 */
export default function SelectoresFiltro({
    filtros,
    catalogos,
    supervisor,
    admin,
    onCambiar,
}: Props) {
    const puestos = catalogos.puestos.filter(
        (p) =>
            filtros.municipio === null || p.municipio_id === filtros.municipio,
    );
    const barrios = catalogos.barrios.filter(
        (b) =>
            filtros.municipio === null || b.municipio_id === filtros.municipio,
    );
    const repetidos = new Set(
        barrios
            .map((b) => b.nombre.toLocaleLowerCase('es'))
            .filter((nombre, i, todos) => todos.indexOf(nombre) !== i),
    );
    const etiquetaBarrio = (b: (typeof barrios)[number]): string => {
        const municipio = catalogos.municipios.find(
            (m) => m.id === b.municipio_id,
        );

        return repetidos.has(b.nombre.toLocaleLowerCase('es')) && municipio
            ? `${b.nombre} (${municipio.nombre})`
            : b.nombre;
    };

    return (
        <>
            <div className="grid gap-1.5">
                <Label htmlFor="filtro-municipio">Municipio</Label>
                <NativeSelect
                    id="filtro-municipio"
                    value={filtros.municipio ?? ''}
                    onChange={(e) => {
                        const municipio = numero(e.target.value);
                        const puesto = catalogos.puestos.find(
                            (p) => p.id === filtros.puesto,
                        );
                        const barrio = catalogos.barrios.find(
                            (b) => b.id === filtros.barrio,
                        );

                        onCambiar({
                            municipio,
                            puesto:
                                municipio === null ||
                                puesto?.municipio_id === municipio
                                    ? filtros.puesto
                                    : null,
                            barrio:
                                municipio === null ||
                                barrio?.municipio_id === municipio
                                    ? filtros.barrio
                                    : null,
                        });
                    }}
                >
                    <option value="">Todos los municipios</option>
                    {catalogos.municipios.map((m) => (
                        <option key={m.id} value={m.id}>
                            {`${m.nombre} (${m.departamento})`}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="filtro-puesto">Puesto</Label>
                <NativeSelect
                    id="filtro-puesto"
                    value={filtros.puesto ?? ''}
                    onChange={(e) =>
                        onCambiar({ puesto: numero(e.target.value) })
                    }
                >
                    <option value="">Todos los puestos</option>
                    {puestos.map((p) => (
                        <option key={p.id} value={p.id}>
                            {p.nombre}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="filtro-barrio">Barrio o vereda</Label>
                <NativeSelect
                    id="filtro-barrio"
                    value={filtros.barrio ?? ''}
                    onChange={(e) =>
                        onCambiar({ barrio: numero(e.target.value) })
                    }
                >
                    <option value="">Todos los barrios</option>
                    {barrios.map((b) => (
                        <option key={b.id} value={b.id}>
                            {etiquetaBarrio(b)}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            {supervisor && (
                <div className="grid gap-1.5">
                    <Label htmlFor="filtro-lider">Líder</Label>
                    <NativeSelect
                        id="filtro-lider"
                        value={filtros.lider ?? ''}
                        onChange={(e) =>
                            onCambiar({ lider: numero(e.target.value) })
                        }
                    >
                        <option value="">Todos los líderes</option>
                        {catalogos.lideres.map((l) => (
                            <option key={l.id} value={l.id}>
                                {`${l.codigo} · ${l.nombre}`}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            )}
            {admin && (
                <div className="grid gap-1.5">
                    <Label htmlFor="filtro-coordinador">Coordinador</Label>
                    <NativeSelect
                        id="filtro-coordinador"
                        value={filtros.coordinador ?? ''}
                        onChange={(e) =>
                            onCambiar({ coordinador: numero(e.target.value) })
                        }
                    >
                        <option value="">Todos los coordinadores</option>
                        {catalogos.coordinadores.map((c) => (
                            <option key={c.id} value={c.id}>
                                {`${c.codigo} · ${c.nombre}`}
                            </option>
                        ))}
                    </NativeSelect>
                </div>
            )}
        </>
    );
}

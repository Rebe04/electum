import { router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import BotonDescarga from '@/components/boton-descarga';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { show } from '@/routes/consultas';
import type {
    FiltrosConsulta,
    OpcionBarrio,
    PestanaConsulta,
} from '@/types/consultas';

type Props = {
    consultaId: number;
    pestana: PestanaConsulta;
    filtros: FiltrosConsulta;
    barrios: OpcionBarrio[];
    errores: Partial<Record<string, string>>;
    /** "⬇ Descargar Excel" con los mismos filtros (RF-CON-10). */
    descarga?: string;
};

/** Filtros de Resultados y Mapa (RF-CON-08): barrio (incluidos inactivos) y fechas, en la URL. */
export default function FiltrosResultados({
    consultaId,
    pestana,
    filtros,
    barrios,
    errores,
    descarga,
}: Props) {
    const [barrio, setBarrio] = useState(
        filtros.barrio === null ? '' : String(filtros.barrio),
    );
    const [desde, setDesde] = useState(filtros.desde ?? '');
    const [hasta, setHasta] = useState(filtros.hasta ?? '');

    function aplicar(e: FormEvent) {
        e.preventDefault();
        router.get(
            show.url(consultaId),
            {
                pestana,
                ...(barrio && { barrio }),
                ...(desde && { desde }),
                ...(hasta && { hasta }),
            },
            { preserveScroll: true },
        );
    }

    return (
        <form
            onSubmit={aplicar}
            className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:grid-cols-[1fr_auto_auto_auto] sm:items-end sm:p-4"
            aria-label="Filtros de resultados"
        >
            <div className="grid gap-1">
                <Label htmlFor="filtro-barrio">Barrio</Label>
                <NativeSelect
                    id="filtro-barrio"
                    value={barrio}
                    onChange={(e) => setBarrio(e.target.value)}
                >
                    <option value="">Todos los barrios</option>
                    {barrios.map((b) => (
                        <option key={b.id} value={b.id}>
                            {b.nombre}
                            {b.activo ? '' : ' (inactivo)'}
                        </option>
                    ))}
                </NativeSelect>
                {errores.barrio && (
                    <p className="text-sm text-peligro">{errores.barrio}</p>
                )}
            </div>
            <div className="grid gap-1">
                <Label htmlFor="filtro-desde">Desde</Label>
                <Input
                    id="filtro-desde"
                    type="date"
                    value={desde}
                    onChange={(e) => setDesde(e.target.value)}
                />
                {errores.desde && (
                    <p className="text-sm text-peligro">{errores.desde}</p>
                )}
            </div>
            <div className="grid gap-1">
                <Label htmlFor="filtro-hasta">Hasta</Label>
                <Input
                    id="filtro-hasta"
                    type="date"
                    value={hasta}
                    onChange={(e) => setHasta(e.target.value)}
                />
                {errores.hasta && (
                    <p className="text-sm text-peligro">{errores.hasta}</p>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    className="bg-consulta text-white hover:bg-consulta/90"
                >
                    Aplicar
                </Button>
                {descarga && (
                    <BotonDescarga href={descarga} sinIcono>
                        ⬇ Descargar Excel
                    </BotonDescarga>
                )}
            </div>
        </form>
    );
}

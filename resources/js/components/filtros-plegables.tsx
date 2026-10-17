import { SlidersHorizontal, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import type { FiltroAplicado } from '@/lib/registros';
import { cn } from '@/lib/utils';

/**
 * "Filtros" que abre y cierra el panel (`panel-filtros`); resaltado y con el número de filtros
 * aplicados cuando hay alguno (Registros e Informes).
 */
export function BotonFiltros({
    abierto,
    aplicados,
    onAlternar,
}: {
    abierto: boolean;
    aplicados: number;
    onAlternar: () => void;
}) {
    return (
        <Button
            variant="outline"
            aria-expanded={abierto}
            aria-controls="panel-filtros"
            onClick={onAlternar}
            className={cn(
                aplicados > 0 &&
                    'border-primario bg-info-fondo text-primario hover:bg-info-fondo/70',
            )}
        >
            <SlidersHorizontal />
            {aplicados > 0 ? `Filtros (${aplicados})` : 'Filtros'}
        </Button>
    );
}

/** Una pill por filtro aplicado (se quita con un toque) y "Limpiar filtros". */
export function PillsFiltros({
    aplicados,
    onQuitar,
    onLimpiar,
}: {
    aplicados: FiltroAplicado[];
    onQuitar: (quitar: FiltroAplicado['quitar']) => void;
    onLimpiar: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2">
            {aplicados.map((pill) => (
                <button
                    key={pill.clave}
                    type="button"
                    aria-label={`Quitar filtro ${pill.texto}`}
                    onClick={() => onQuitar(pill.quitar)}
                    className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-info-fondo px-3 text-sm font-semibold text-info outline-none hover:bg-info-fondo/70 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    {pill.texto}
                    <X aria-hidden className="size-4" />
                </button>
            ))}
            <Button variant="ghost" size="sm" onClick={onLimpiar}>
                Limpiar filtros
            </Button>
        </div>
    );
}

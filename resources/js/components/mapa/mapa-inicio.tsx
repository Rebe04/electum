import { useState } from 'react';
import MapaNivel from '@/components/mapa/mapa-nivel';
import { cn } from '@/lib/utils';
import type { ClaveNivel, MapaInicio as Mapa } from '@/types/mapa';

/**
 * Mapa del municipio en Inicio (RF-INF-06): pestañas "Casco urbano" y "Veredas" con el mismo
 * dibujo de la pantalla Mapa, sin filtros. La lista de barrios queda debajo.
 */
export default function MapaInicio({ mapa }: { mapa: Mapa }) {
    const [elegido, setElegido] = useState<ClaveNivel | null>(null);
    const actual =
        mapa.niveles.find((n) => n.clave === elegido) ?? mapa.niveles[0];

    if (!actual) {
        return null;
    }

    return (
        <div className="grid gap-3">
            {mapa.niveles.length > 1 && (
                <div
                    role="tablist"
                    aria-label="Nivel del mapa"
                    className="flex gap-2"
                >
                    {mapa.niveles.map((n) => (
                        <button
                            key={n.clave}
                            type="button"
                            role="tab"
                            aria-selected={n.clave === actual.clave}
                            onClick={() => setElegido(n.clave)}
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold whitespace-nowrap',
                                n.clave === actual.clave
                                    ? 'border-primario bg-primario text-white'
                                    : 'border-borde bg-superficie text-texto hover:bg-info-fondo',
                            )}
                        >
                            {n.titulo}
                        </button>
                    ))}
                </div>
            )}
            <MapaNivel
                key={actual.clave}
                nivel={actual}
                datos={mapa.datos}
                municipio={mapa.municipio}
                className="max-h-[340px]"
            />
        </div>
    );
}

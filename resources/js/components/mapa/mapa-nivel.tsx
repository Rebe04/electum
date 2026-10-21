import { useState } from 'react';
import MapaZonas from '@/components/mapa/mapa-zonas';
import { Button } from '@/components/ui/button';
import { useArchivoMapa } from '@/hooks/use-archivo-mapa';
import { degradado } from '@/lib/escala-color';
import { num } from '@/lib/formato';
import {
    TEXTOS_REFERIDOS,
    vistaBarrios,
    vistaDepartamento,
    vistaVeredas,
} from '@/lib/mapa';
import type { TextosMapa, VistaNivel } from '@/lib/mapa';
import { cn } from '@/lib/utils';
import type {
    ArchivoDepartamento,
    ArchivoMunicipio,
    DatosNiveles,
    NivelMapa,
} from '@/types/mapa';

type Props = {
    nivel: NivelMapa;
    datos: DatosNiveles;
    /** Nombre del municipio predeterminado, para los textos. */
    municipio: string;
    className?: string;
    /** Lo que se cuenta: referidos (por defecto) o unidades entregadas (RF-ALM-10). */
    textos?: TextosMapa;
};

function vistaDe(
    nivel: NivelMapa,
    archivo: ArchivoDepartamento | ArchivoMunicipio,
    datos: DatosNiveles,
    municipio: string,
    textos: TextosMapa,
): VistaNivel | null {
    if (nivel.clave === 'departamento') {
        return 'zonas' in archivo
            ? vistaDepartamento(
                  archivo,
                  { municipios: datos.municipios ?? [] },
                  textos,
              )
            : null;
    }

    const geo = 'municipio' in archivo ? archivo[nivel.clave] : undefined;

    if (!geo) {
        return null;
    }

    return nivel.clave === 'veredas'
        ? vistaVeredas(geo, datos, municipio, textos)
        : vistaBarrios(geo, datos, municipio, nivel.archivo, textos);
}

/**
 * Un nivel del mapa (RF-MAP-03): carga su archivo estático, dibuja las zonas con la escala de
 * color y muestra la ficha de la zona tocada, la leyenda y la fuente del plano.
 */
export default function MapaNivel({
    nivel,
    datos,
    municipio,
    className,
    textos = TEXTOS_REFERIDOS,
}: Props) {
    const {
        datos: archivo,
        error,
        reintentar,
    } = useArchivoMapa<ArchivoDepartamento | ArchivoMunicipio>(nivel.archivo);
    const [seleccionada, setSeleccionada] = useState<string | null>(null);
    const vista = archivo
        ? vistaDe(nivel, archivo, datos, municipio, textos)
        : null;
    const ficha =
        vista && seleccionada ? vista.fichas[seleccionada] : undefined;

    if (error || (archivo && !vista)) {
        return (
            <div
                role="alert"
                className={cn(
                    'grid place-content-center gap-3 rounded-tarjeta border border-borde bg-neutro-fondo p-4 text-center',
                    className,
                )}
            >
                <p className="text-sm">
                    No se pudo cargar el mapa. Revise la conexión.
                </p>
                <Button type="button" variant="outline" onClick={reintentar}>
                    Reintentar
                </Button>
            </div>
        );
    }

    if (!vista) {
        return (
            <div
                role="status"
                className={cn(
                    'h-64 animate-pulse rounded-tarjeta bg-neutro-fondo',
                    className,
                )}
            >
                <span className="sr-only">Cargando el mapa…</span>
            </div>
        );
    }

    return (
        <div className="grid gap-3">
            <MapaZonas
                lienzo={vista.lienzo}
                zonas={vista.zonas}
                borde={vista.borde}
                fondo={vista.fondo}
                descripcion={vista.descripcion}
                seleccionada={seleccionada}
                onSeleccionar={setSeleccionada}
                className={className}
            />

            <div aria-live="polite" className="min-h-12">
                {ficha ? (
                    <div className="rounded-control border border-borde bg-superficie px-3 py-2">
                        <p className="font-semibold">{ficha.titulo}</p>
                        {ficha.lineas.map((linea) => (
                            <p key={linea} className="text-sm text-suave">
                                {linea}
                            </p>
                        ))}
                    </div>
                ) : (
                    <p className="text-sm text-suave">
                        Toque una zona para ver el detalle.
                    </p>
                )}
            </div>

            <LeyendaMapa titulo={vista.leyenda} maximo={vista.maximo} />

            <div className="grid gap-1 text-xs text-suave">
                <p>Fuente: {vista.fuente}</p>
                {vista.nota && <p>{vista.nota}</p>}
            </div>
        </div>
    );
}

/** Degradado de la escala con sus extremos "1" y el máximo (es-CO). */
export function LeyendaMapa({
    titulo,
    maximo,
}: {
    titulo: string;
    maximo: number;
}) {
    return (
        <div className="grid gap-1">
            <p className="text-sm font-semibold">{titulo}</p>
            <div
                aria-hidden="true"
                className="h-3 rounded-full"
                style={{ backgroundImage: degradado() }}
            />
            <div className="flex justify-between text-xs text-suave tabular-nums">
                <span>1</span>
                <span>{num(maximo)}</span>
            </div>
        </div>
    );
}

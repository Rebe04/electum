import { useState } from 'react';
import {
    AvisoUsoInterno,
    ParaReforzar,
} from '@/components/consultas/resultados-consulta';
import MapaZonas from '@/components/mapa/mapa-zonas';
import { Button } from '@/components/ui/button';
import { useArchivoMapa } from '@/hooks/use-archivo-mapa';
import {
    colorCandidato,
    lideresDeLeyenda,
    POCAS,
    vistaResultados,
} from '@/lib/mapa-resultados';
import { cn } from '@/lib/utils';
import type {
    MapaResultados as Datos,
    ResultadosConsulta,
} from '@/types/consultas';
import type { ArchivoMunicipio } from '@/types/mapa';

type Props = {
    mapa: Datos | null;
    reforzar: ResultadosConsulta['reforzar'];
    conPrincipal: boolean;
};

/** Pestaña "Mapa" de una consulta (RF-CON-09): quién va adelante por zona, con los mismos filtros. */
export default function MapaResultados({
    mapa,
    reforzar,
    conPrincipal,
}: Props) {
    const [clave, setClave] = useState<'barrios' | 'veredas'>('barrios');

    if (mapa === null) {
        return (
            <div className="grid gap-4">
                <AvisoUsoInterno />
                <p className="rounded-tarjeta bg-superficie p-4 text-suave shadow-tarjeta">
                    {conPrincipal
                        ? 'El municipio de la campaña aún no tiene mapa de barrios y veredas.'
                        : 'Marque una pregunta principal en Configuración para ver el mapa.'}
                </p>
                <ParaReforzar reforzar={reforzar} />
            </div>
        );
    }

    const nivel =
        mapa.niveles.find((n) => n.clave === clave) ?? mapa.niveles[0];
    const leyenda = lideresDeLeyenda(mapa.candidatos, [
        ...mapa.barrios,
        ...mapa.veredas,
        mapa.casco,
    ]);

    return (
        <div className="grid gap-4">
            <AvisoUsoInterno />
            {mapa.niveles.length > 1 && (
                <div
                    className="flex gap-2"
                    role="tablist"
                    aria-label="Nivel del mapa"
                >
                    {mapa.niveles.map((n) => (
                        <button
                            key={n.clave}
                            type="button"
                            role="tab"
                            aria-selected={n.clave === nivel?.clave}
                            className={cn(
                                'inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-semibold',
                                n.clave === nivel?.clave
                                    ? 'border-consulta bg-consulta text-white'
                                    : 'border-borde bg-superficie',
                            )}
                            onClick={() => setClave(n.clave)}
                        >
                            {n.titulo}
                        </button>
                    ))}
                </div>
            )}

            {nivel && (
                <NivelResultados key={nivel.clave} nivel={nivel} mapa={mapa} />
            )}

            <div className="grid gap-2 rounded-tarjeta bg-superficie p-3 shadow-tarjeta">
                <p className="text-sm font-semibold">Quién va adelante</p>
                <ul className="flex flex-wrap gap-3 text-sm">
                    {leyenda.map((c) => (
                        <li key={c} className="flex items-center gap-1.5">
                            <span
                                aria-hidden="true"
                                className="inline-block size-3 rounded-full"
                                style={{
                                    backgroundColor: colorCandidato(
                                        mapa.candidatos,
                                        c,
                                    ),
                                }}
                            />
                            {c}
                        </li>
                    ))}
                    <li className="flex items-center gap-1.5">
                        <span
                            aria-hidden="true"
                            className="inline-block size-3 rounded-full"
                            style={{ backgroundColor: POCAS }}
                        />
                        Menos de 30 consultas
                    </li>
                </ul>
                <p className="text-xs text-suave">
                    Entre más fuerte el color, mayor la ventaja.
                </p>
            </div>

            <ParaReforzar reforzar={reforzar} />

            {mapa.no_ubicados.length > 0 && (
                <p className="text-sm text-suave">
                    No están en el plano: {mapa.no_ubicados.join(', ')}.
                </p>
            )}
        </div>
    );
}

function NivelResultados({
    nivel,
    mapa,
}: {
    nivel: Datos['niveles'][number];
    mapa: Datos;
}) {
    const {
        datos: archivo,
        error,
        reintentar,
    } = useArchivoMapa<ArchivoMunicipio>(nivel.archivo);
    const [seleccionada, setSeleccionada] = useState<string | null>(null);
    const geo = archivo?.[nivel.clave];

    if (error || (archivo && !geo)) {
        return (
            <div
                role="alert"
                className="grid place-content-center gap-3 rounded-tarjeta border border-borde bg-neutro-fondo p-4 text-center"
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

    if (!geo) {
        return (
            <div
                role="status"
                className="h-64 animate-pulse rounded-tarjeta bg-neutro-fondo"
            >
                <span className="sr-only">Cargando el mapa…</span>
            </div>
        );
    }

    const fondo =
        nivel.clave === 'barrios' && geo.fondo
            ? new URL(geo.fondo, new URL(nivel.archivo, window.location.origin))
                  .pathname
            : undefined;
    const vista = vistaResultados(
        geo,
        nivel.clave === 'barrios' ? mapa.barrios : mapa.veredas,
        mapa.candidatos,
        `Mapa de ${mapa.municipio} por ${nivel.clave === 'barrios' ? 'barrios' : 'veredas'}`,
        nivel.clave === 'veredas' ? mapa.casco : undefined,
        fondo,
    );
    const ficha = seleccionada ? vista.fichas[seleccionada] : undefined;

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
            />
            <div aria-live="polite" className="min-h-12">
                {ficha ? (
                    <div className="rounded-control border border-borde bg-superficie px-3 py-2">
                        <p className="font-semibold">{ficha.titulo}</p>
                        {ficha.lineas.map((l) => (
                            <p key={l} className="text-sm text-suave">
                                {l}
                            </p>
                        ))}
                    </div>
                ) : (
                    <p className="text-sm text-suave">
                        Toque una zona para ver el detalle.
                    </p>
                )}
            </div>
            <div className="grid gap-1 text-xs text-suave">
                <p>Fuente: {vista.fuente}</p>
                {vista.nota && <p>{vista.nota}</p>}
            </div>
        </div>
    );
}

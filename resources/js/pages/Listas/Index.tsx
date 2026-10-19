import { Head, router } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';
import Confirmar from '@/components/confirmar';
import FilaLista from '@/components/listas/fila-lista';
import ImportarPuestos from '@/components/listas/importar-puestos';
import ModalMesas from '@/components/listas/modal-mesas';
import ModalNombre from '@/components/listas/modal-nombre';
import TarjetaLista from '@/components/listas/tarjeta-lista';
import SelectorMunicipio from '@/components/selector-municipio';
import { Button } from '@/components/ui/button';
import { mostrarAviso } from '@/lib/avisos';
import { num } from '@/lib/formato';
import * as rutasBarrios from '@/routes/barrios';
import * as rutasCandidatos from '@/routes/candidatos';
import * as rutasPuestos from '@/routes/puestos';
import * as rutasResponsabilidades from '@/routes/responsabilidades';
import type {
    Barrio,
    CandidatoLista,
    Catalogo,
    MunicipioOpcion,
    OficialesMunicipio,
    Puesto,
    Responsabilidad,
} from '@/types/listas';

type Props = {
    puestos: Puesto[];
    barrios: Barrio[];
    responsabilidades: Responsabilidad[];
    candidatos: CandidatoLista[];
    municipios: MunicipioOpcion[];
    municipio_predeterminado: number;
    oficiales: OficialesMunicipio[];
};

type Elemento = { id: number; nombre: string; activo: boolean };

type Accion =
    | { tipo: 'renombrar' | 'eliminar'; catalogo: Catalogo; elemento: Elemento }
    | { tipo: 'mesas'; puesto: Puesto };

const RUTAS = {
    puestos: rutasPuestos,
    barrios: rutasBarrios,
    responsabilidades: rutasResponsabilidades,
    candidatos: rutasCandidatos,
} as const;

const registros = (n: number) => `${num(n)} registro(s)`;
const testigos = (n: number) => `${num(n)} testigo(s)`;

function metaPuesto(p: Puesto): string[] {
    return [
        p.municipio ?? 'Sin municipio',
        p.mesas ? `${num(p.mesas)} mesas` : 'Mesas sin definir',
        p.testigos > 0
            ? `${registros(p.usos)} · ${testigos(p.testigos)}`
            : registros(p.usos),
    ];
}

// RF-LIS-01 a RF-LIS-08 · doc 06 §5.8. Cada tarjeta envía su carga con su propio errorBag,
// así un error de una no aparece en las otras.
export default function ListasIndex({
    puestos,
    barrios,
    responsabilidades,
    candidatos,
    municipios,
    municipio_predeterminado,
    oficiales,
}: Props) {
    const [municipio, setMunicipio] = useState<number | null>(
        municipio_predeterminado,
    );
    const [municipioBarrios, setMunicipioBarrios] = useState<number | null>(
        municipio_predeterminado,
    );
    const [accion, setAccion] = useState<Accion | null>(null);
    const [oficial, setOficial] = useState<OficialesMunicipio | null>(null);
    const [importando, setImportando] = useState(false);
    // Activar/Desactivar y ↑ ↓ esperan la respuesta: dos clics seguidos no envían dos cambios.
    const [ocupado, setOcupado] = useState(false);
    const cerrar = () => setAccion(null);
    const visita = {
        preserveScroll: true,
        onStart: () => setOcupado(true),
        onFinish: () => setOcupado(false),
    };

    function cambiarActivo(catalogo: Catalogo, elemento: Elemento) {
        router.put(
            RUTAS[catalogo].update.url(elemento.id),
            { activo: !elemento.activo },
            visita,
        );
    }

    function mover(candidato: CandidatoLista, direccion: 'arriba' | 'abajo') {
        router.put(
            rutasCandidatos.update.url(candidato.id),
            { mover: direccion },
            visita,
        );
    }

    /** Si está en uso, el servidor no lo elimina: el motivo llega como error y se avisa. */
    function eliminar(catalogo: Catalogo, elemento: Elemento) {
        return new Promise<boolean>((resolve) => {
            router.delete(RUTAS[catalogo].destroy.url(elemento.id), {
                preserveScroll: true,
                errorBag: 'eliminar',
                onError: (errores) => {
                    if (errores.nombre) {
                        mostrarAviso({
                            tipo: 'error',
                            mensaje: errores.nombre,
                        });
                    }
                },
                onFinish: () => resolve(true),
            });
        });
    }

    /** RF-LIS-07: agrega los nombres del mapa; un error (sin mapa) se avisa. */
    function cargarOficiales(municipio: OficialesMunicipio) {
        return new Promise<boolean>((resolve) => {
            router.post(
                rutasBarrios.oficiales.url(),
                { municipio: municipio.municipio },
                {
                    preserveScroll: true,
                    errorBag: 'oficiales',
                    onError: (errores) => {
                        if (errores.municipio) {
                            mostrarAviso({
                                tipo: 'error',
                                mensaje: errores.municipio,
                            });
                        }
                    },
                    onFinish: () => resolve(true),
                },
            );
        });
    }

    function acciones(catalogo: Catalogo, elemento: Elemento) {
        return (
            <>
                <Button
                    variant="outline"
                    aria-label={`Renombrar ${elemento.nombre}`}
                    onClick={() =>
                        setAccion({ tipo: 'renombrar', catalogo, elemento })
                    }
                >
                    Renombrar
                </Button>
                <Button
                    variant="outline"
                    aria-label={`${elemento.activo ? 'Desactivar' : 'Activar'} ${elemento.nombre}`}
                    disabled={ocupado}
                    onClick={() => cambiarActivo(catalogo, elemento)}
                >
                    {elemento.activo ? 'Desactivar' : 'Activar'}
                </Button>
                <Button
                    variant="outline"
                    className="text-peligro"
                    aria-label={`Eliminar ${elemento.nombre}`}
                    onClick={() =>
                        setAccion({ tipo: 'eliminar', catalogo, elemento })
                    }
                >
                    Eliminar
                </Button>
            </>
        );
    }

    return (
        <>
            <Head title="Listas" />

            <div className="grid gap-4">
                <div>
                    <h1 className="font-semibold">Listas</h1>
                    <p className="text-suave">
                        Estas listas alimentan los formularios. Un elemento en
                        uso no se puede borrar, pero sí desactivar para que no
                        aparezca más.
                    </p>
                </div>

                <div className="grid items-start gap-4 md:grid-cols-2">
                    <TarjetaLista
                        clave="puestos"
                        titulo="Puestos de votación"
                        total={puestos.length}
                        ayuda='Elija el municipio y pegue sus puestos. Luego use "Mesas" para indicar cuántas mesas tiene cada puesto.'
                        etiqueta="Puestos (uno por línea)"
                        extra={
                            <Button
                                type="button"
                                variant="outline"
                                className="justify-self-start"
                                onClick={() => setImportando(true)}
                            >
                                Cargar desde Excel
                            </Button>
                        }
                        placeholder="Uno por línea"
                        accion={rutasPuestos.store.form()}
                        antes={(errores) => (
                            <SelectorMunicipio
                                id="puestos"
                                municipios={municipios}
                                valor={municipio}
                                onCambiar={setMunicipio}
                                error={errores.municipio_id}
                            />
                        )}
                        vacio="Aún no hay puestos de votación."
                    >
                        {puestos.map((p) => (
                            <FilaLista
                                key={p.id}
                                nombre={p.nombre}
                                activo={p.activo}
                                meta={metaPuesto(p)}
                                acciones={
                                    <>
                                        <Button
                                            variant="outline"
                                            aria-label={`Mesas de ${p.nombre}`}
                                            onClick={() =>
                                                setAccion({
                                                    tipo: 'mesas',
                                                    puesto: p,
                                                })
                                            }
                                        >
                                            Mesas
                                        </Button>
                                        {acciones('puestos', p)}
                                    </>
                                }
                            />
                        ))}
                    </TarjetaLista>

                    <TarjetaLista
                        clave="barrios"
                        titulo="Barrios y veredas"
                        total={barrios.length}
                        extra={
                            oficiales.length > 0 && (
                                <div className="grid gap-2">
                                    <p className="text-sm text-suave">
                                        Use los nombres del mapa para que cada
                                        registro aparezca en su barrio o vereda.
                                    </p>
                                    {oficiales.map((o) => (
                                        <Button
                                            key={o.municipio}
                                            type="button"
                                            variant="outline"
                                            onClick={() => setOficial(o)}
                                        >
                                            {`Cargar los oficiales de ${o.nombre}`}
                                        </Button>
                                    ))}
                                </div>
                            )
                        }
                        ayuda="Elija el municipio y pegue sus barrios y veredas."
                        etiqueta="Barrios o veredas (uno por línea)"
                        placeholder="Uno por línea"
                        accion={rutasBarrios.store.form()}
                        antes={(errores) => (
                            <SelectorMunicipio
                                id="barrios"
                                municipios={municipios}
                                valor={municipioBarrios}
                                onCambiar={setMunicipioBarrios}
                                error={errores.municipio_id}
                            />
                        )}
                        vacio="Aún no hay barrios ni veredas."
                    >
                        {barrios.map((b) => (
                            <FilaLista
                                key={b.id}
                                nombre={b.nombre}
                                activo={b.activo}
                                meta={[b.municipio, registros(b.usos)]}
                                acciones={acciones('barrios', b)}
                            />
                        ))}
                    </TarjetaLista>

                    <TarjetaLista
                        clave="responsabilidades"
                        titulo="Responsabilidades de testigos"
                        total={responsabilidades.length}
                        ayuda="Funciones que se pueden asignar a cada testigo electoral."
                        etiqueta="Responsabilidades (una por línea)"
                        placeholder="Una por línea"
                        accion={rutasResponsabilidades.store.form()}
                        vacio="Aún no hay responsabilidades."
                    >
                        {responsabilidades.map((r) => (
                            <FilaLista
                                key={r.id}
                                nombre={r.nombre}
                                activo={r.activo}
                                meta={[testigos(r.testigos)]}
                                acciones={acciones('responsabilidades', r)}
                            />
                        ))}
                    </TarjetaLista>

                    <TarjetaLista
                        clave="candidatos"
                        titulo="Candidatos del E-14"
                        total={candidatos.length}
                        etiqueta="Candidatos o listas (uno por línea)"
                        placeholder="Uno por línea, en el orden del tarjetón"
                        nota="Candidatos o listas que los testigos digitan al reportar cada mesa. Los votos en blanco, nulos y no marcados ya vienen incluidos."
                        accion={rutasCandidatos.store.form()}
                        vacio="Aún no hay candidatos."
                    >
                        {candidatos.map((c, i) => (
                            <FilaLista
                                key={c.id}
                                nombre={c.nombre}
                                activo={c.activo}
                                meta={
                                    c.usos > 0
                                        ? [`En ${num(c.usos)} reporte(s) E-14`]
                                        : []
                                }
                                acciones={
                                    <>
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label={`Subir ${c.nombre}`}
                                            disabled={ocupado || i === 0}
                                            onClick={() => mover(c, 'arriba')}
                                        >
                                            <ArrowUp aria-hidden />
                                        </Button>
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label={`Bajar ${c.nombre}`}
                                            disabled={
                                                ocupado ||
                                                i === candidatos.length - 1
                                            }
                                            onClick={() => mover(c, 'abajo')}
                                        >
                                            <ArrowDown aria-hidden />
                                        </Button>
                                        {acciones('candidatos', c)}
                                    </>
                                }
                            />
                        ))}
                    </TarjetaLista>
                </div>
            </div>

            {importando && (
                <ImportarPuestos onCerrar={() => setImportando(false)} />
            )}
            {accion?.tipo === 'renombrar' && (
                <ModalNombre
                    key={`${accion.catalogo}-${accion.elemento.id}`}
                    url={RUTAS[accion.catalogo].update.url(accion.elemento.id)}
                    nombre={accion.elemento.nombre}
                    onCerrar={cerrar}
                />
            )}
            {accion?.tipo === 'mesas' && (
                <ModalMesas
                    key={accion.puesto.id}
                    url={rutasPuestos.update.url(accion.puesto.id)}
                    puesto={accion.puesto.nombre}
                    mesas={accion.puesto.mesas}
                    onCerrar={cerrar}
                />
            )}
            <Confirmar
                abierto={oficial !== null}
                onCerrar={() => setOficial(null)}
                titulo="Cargar barrios y veredas oficiales"
                mensaje={
                    oficial
                        ? `Se agregarán los ${num(oficial.barrios)} barrios y las ${num(oficial.veredas)} veredas de ${oficial.nombre} con los mismos nombres del mapa. Los que ya existan no se repiten.`
                        : ''
                }
                textoConfirmar="Cargar"
                onConfirmar={() => (oficial ? cargarOficiales(oficial) : false)}
            />

            <Confirmar
                abierto={accion?.tipo === 'eliminar'}
                onCerrar={cerrar}
                titulo={
                    accion?.tipo === 'eliminar'
                        ? `¿Eliminar "${accion.elemento.nombre}"?`
                        : ''
                }
                mensaje="Si está en uso no se elimina: desactívelo para que no aparezca más."
                textoConfirmar="Eliminar"
                peligro
                onConfirmar={() =>
                    accion?.tipo === 'eliminar'
                        ? eliminar(accion.catalogo, accion.elemento)
                        : false
                }
            />
        </>
    );
}

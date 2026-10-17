import { Head, Link, router, usePage } from '@inertiajs/react';
import { SlidersHorizontal, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import Confirmar from '@/components/confirmar';
import Paginacion from '@/components/paginacion';
import DescartarReferido from '@/components/referidos/descartar-referido';
import EditarReferido from '@/components/referidos/editar-referido';
import TarjetaReferido from '@/components/referidos/tarjeta-referido';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { mostrarAviso } from '@/lib/avisos';
import { num } from '@/lib/formato';
import {
    consultaRegistros,
    filtrosAplicados,
    hayFiltros,
    normalizarBusqueda,
} from '@/lib/registros';
import { cn } from '@/lib/utils';
import {
    create,
    destroy,
    index,
    restaurar as rutaRestaurar,
} from '@/routes/referidos';
import type { Paginador } from '@/types';
import type { MunicipioOpcion } from '@/types/listas';
import type {
    CatalogosRegistros,
    EstadoFiltro,
    FilaReferido,
    FiltrosRegistros,
} from '@/types/referidos';

type Props = {
    filas: Paginador<FilaReferido>;
    filtros: FiltrosRegistros;
    catalogos: CatalogosRegistros;
    /** Lista completa para editar: prop opcional que pide el primer modal de edición. */
    municipios?: MunicipioOpcion[];
};

type Accion = {
    tipo: 'editar' | 'descartar' | 'restaurar' | 'eliminar';
    fila: FilaReferido;
};

/** Espera de la búsqueda mientras se escribe (RF-REF-05). */
const ESPERA_BUSQUEDA = 350;

const ESTADOS: { valor: EstadoFiltro; etiqueta: string }[] = [
    { valor: 'activo', etiqueta: 'Activos' },
    { valor: 'descartado', etiqueta: 'Descartados' },
    { valor: 'todos', etiqueta: 'Todos' },
];

/** Filtros en la URL; sin ninguno, `?limpiar=1` para que el servidor olvide los guardados. */
function filtrar(filtros: FiltrosRegistros): void {
    router.get(index.url(), consultaRegistros(filtros), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const numero = (valor: string): number | null =>
    valor === '' ? null : Number(valor);

/** Restaurar o eliminar; un rechazo del servidor (p. ej. conflicto) llega como aviso. */
function visitar(metodo: 'post' | 'delete', url: string): Promise<boolean> {
    return new Promise((terminar) => {
        const opciones = {
            preserveScroll: true,
            onError: (errores: Record<string, string>) => {
                const [mensaje] = Object.values(errores);

                if (mensaje) {
                    mostrarAviso({ tipo: 'error', mensaje });
                }
            },
            onFinish: () => terminar(true),
        };

        if (metodo === 'post') {
            router.post(url, {}, opciones);
        } else {
            router.delete(url, opciones);
        }
    });
}

// RF-REF-05…09 · doc 06 §5.4. El alcance (RN-02) lo aplica el servidor: aquí solo se ocultan
// las acciones que el rol no tiene (el servidor responde 403 o 404 de todos modos).
export default function RegistrosIndex({
    filas,
    filtros,
    catalogos,
    municipios,
}: Props) {
    const { auth, app } = usePage().props;
    const supervisor = auth.can.supervisar === true;
    const admin = auth.can.administrar === true;
    // El soporte edita un descartado sin restaurarlo (RF-REF-06, RN-20).
    const soporte = auth.user?.soporte === true;
    const titulo = supervisor ? 'Registros' : 'Mis registros';
    const [accion, setAccion] = useState<Accion | null>(null);
    const [q, setQ] = useState(filtros.q);
    // Cerrado al entrar (más espacio para las tarjetas); lo aplicado se ve en las pills.
    const [abierto, setAbierto] = useState(false);
    const aplicados = filtrosAplicados(filtros, catalogos);
    const cerrar = () => setAccion(null);

    useEffect(() => {
        // Se compara normalizada: si no, "Ana " nunca igualaría a "Ana" y se pediría sin parar.
        if (normalizarBusqueda(q) === filtros.q) {
            return;
        }

        const espera = setTimeout(
            () => filtrar({ ...filtros, q }),
            ESPERA_BUSQUEDA,
        );

        return () => clearTimeout(espera);
    }, [q, filtros]);

    const puestos = catalogos.puestos.filter(
        (p) =>
            filtros.municipio === null || p.municipio_id === filtros.municipio,
    );

    function cambiar(cambios: Partial<FiltrosRegistros>) {
        filtrar({ ...filtros, q, ...cambios });
    }

    function editar(fila: FilaReferido) {
        if (municipios === undefined) {
            router.reload({ only: ['municipios'] });
        }

        setAccion({ tipo: 'editar', fila });
    }

    function limpiar() {
        setQ('');
        router.get(index.url({ query: { limpiar: 1 } }));
    }

    return (
        <>
            <Head title={titulo} />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-semibold">{titulo}</h1>
                        <p className="text-suave">{`${num(filas.total)} registro(s)`}</p>
                    </div>
                    <Button asChild>
                        <Link href={create.url()}>+ Registrar</Link>
                    </Button>
                </div>

                <section
                    aria-label="Filtros"
                    className="grid gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:p-4"
                >
                    <div className="flex gap-2">
                        <Label htmlFor="filtro-q" className="sr-only">
                            Buscar
                        </Label>
                        <Input
                            id="filtro-q"
                            type="search"
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Buscar por nombre, cédula o teléfono"
                            autoComplete="off"
                            className="min-w-0 flex-1"
                        />
                        <Button
                            variant="outline"
                            aria-expanded={abierto}
                            aria-controls="panel-filtros"
                            onClick={() => setAbierto((valor) => !valor)}
                            className={cn(
                                aplicados.length > 0 &&
                                    'border-primario bg-info-fondo text-primario hover:bg-info-fondo/70',
                            )}
                        >
                            <SlidersHorizontal />
                            {aplicados.length > 0
                                ? `Filtros (${aplicados.length})`
                                : 'Filtros'}
                        </Button>
                    </div>

                    {/* Pills de lo aplicado; con solo la búsqueda queda "Limpiar filtros". */}
                    {hayFiltros({ ...filtros, q }) && (
                        <div className="flex flex-wrap items-center gap-2">
                            {aplicados.map((pill) => (
                                <button
                                    key={pill.clave}
                                    type="button"
                                    aria-label={`Quitar filtro ${pill.texto}`}
                                    onClick={() => cambiar(pill.quitar)}
                                    className="inline-flex min-h-9 items-center gap-1.5 rounded-full bg-info-fondo px-3 text-sm font-semibold text-info outline-none hover:bg-info-fondo/70 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    {pill.texto}
                                    <X aria-hidden className="size-4" />
                                </button>
                            ))}
                            <Button variant="ghost" size="sm" onClick={limpiar}>
                                Limpiar filtros
                            </Button>
                        </div>
                    )}

                    {abierto && (
                        <div
                            id="panel-filtros"
                            className="grid gap-3 border-t border-borde pt-3 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="filtro-municipio">
                                    Municipio
                                </Label>
                                <NativeSelect
                                    id="filtro-municipio"
                                    value={filtros.municipio ?? ''}
                                    onChange={(e) => {
                                        const municipio = numero(
                                            e.target.value,
                                        );
                                        const puesto = catalogos.puestos.find(
                                            (p) => p.id === filtros.puesto,
                                        );

                                        cambiar({
                                            municipio,
                                            puesto:
                                                municipio === null ||
                                                puesto?.municipio_id ===
                                                    municipio
                                                    ? filtros.puesto
                                                    : null,
                                        });
                                    }}
                                >
                                    <option value="">
                                        Todos los municipios
                                    </option>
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
                                        cambiar({
                                            puesto: numero(e.target.value),
                                        })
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
                                <Label htmlFor="filtro-barrio">
                                    Barrio o vereda
                                </Label>
                                <NativeSelect
                                    id="filtro-barrio"
                                    value={filtros.barrio ?? ''}
                                    onChange={(e) =>
                                        cambiar({
                                            barrio: numero(e.target.value),
                                        })
                                    }
                                >
                                    <option value="">Todos los barrios</option>
                                    {catalogos.barrios.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.nombre}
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
                                            cambiar({
                                                lider: numero(e.target.value),
                                            })
                                        }
                                    >
                                        <option value="">
                                            Todos los líderes
                                        </option>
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
                                    <Label htmlFor="filtro-coordinador">
                                        Coordinador
                                    </Label>
                                    <NativeSelect
                                        id="filtro-coordinador"
                                        value={filtros.coordinador ?? ''}
                                        onChange={(e) =>
                                            cambiar({
                                                coordinador: numero(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                    >
                                        <option value="">
                                            Todos los coordinadores
                                        </option>
                                        {catalogos.coordinadores.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {`${c.codigo} · ${c.nombre}`}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            )}
                            {supervisor && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="filtro-estado">
                                        Estado
                                    </Label>
                                    <NativeSelect
                                        id="filtro-estado"
                                        value={filtros.estado}
                                        onChange={(e) =>
                                            cambiar({
                                                estado: e.target
                                                    .value as EstadoFiltro,
                                            })
                                        }
                                    >
                                        {ESTADOS.map((estado) => (
                                            <option
                                                key={estado.valor}
                                                value={estado.valor}
                                            >
                                                {estado.etiqueta}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </div>
                            )}
                            <div className="flex flex-wrap items-center gap-x-5 gap-y-2 sm:col-span-2 lg:col-span-4">
                                <div className="flex min-h-11 items-center gap-3">
                                    <Checkbox
                                        id="filtro-sin-mesa"
                                        checked={filtros.sin_mesa}
                                        onCheckedChange={(valor) =>
                                            cambiar({
                                                sin_mesa: valor === true,
                                            })
                                        }
                                    />
                                    <Label
                                        htmlFor="filtro-sin-mesa"
                                        className="font-normal"
                                    >
                                        Sin mesa
                                    </Label>
                                </div>
                                <div className="flex min-h-11 items-center gap-3">
                                    <Checkbox
                                        id="filtro-duplicados"
                                        checked={filtros.duplicados}
                                        onCheckedChange={(valor) =>
                                            cambiar({
                                                duplicados: valor === true,
                                            })
                                        }
                                    />
                                    <Label
                                        htmlFor="filtro-duplicados"
                                        className="font-normal"
                                    >
                                        Duplicados
                                    </Label>
                                </div>
                            </div>
                        </div>
                    )}
                </section>

                {filas.data.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-6 text-center text-suave shadow-tarjeta">
                        No hay registros con estos filtros.
                    </p>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {filas.data.map((fila) => {
                            const activo = fila.estado === 'activo';

                            return (
                                <TarjetaReferido
                                    key={fila.id}
                                    fila={fila}
                                    supervisor={supervisor}
                                    acciones={
                                        <>
                                            {(activo || soporte) && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Editar ${fila.nombre_completo}`}
                                                    onClick={() => editar(fila)}
                                                >
                                                    Editar
                                                </Button>
                                            )}
                                            {supervisor && activo && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Descartar ${fila.nombre_completo}`}
                                                    onClick={() =>
                                                        setAccion({
                                                            tipo: 'descartar',
                                                            fila,
                                                        })
                                                    }
                                                >
                                                    Descartar
                                                </Button>
                                            )}
                                            {supervisor && !activo && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    aria-label={`Restaurar ${fila.nombre_completo}`}
                                                    onClick={() =>
                                                        setAccion({
                                                            tipo: 'restaurar',
                                                            fila,
                                                        })
                                                    }
                                                >
                                                    Restaurar
                                                </Button>
                                            )}
                                            {admin && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    className="text-peligro"
                                                    aria-label={`Eliminar ${fila.nombre_completo}`}
                                                    onClick={() =>
                                                        setAccion({
                                                            tipo: 'eliminar',
                                                            fila,
                                                        })
                                                    }
                                                >
                                                    Eliminar
                                                </Button>
                                            )}
                                        </>
                                    }
                                />
                            );
                        })}
                    </ul>
                )}

                <Paginacion paginador={filas} />
            </div>

            {accion?.tipo === 'editar' && auth.user && (
                <EditarReferido
                    key={accion.fila.id}
                    fila={accion.fila}
                    municipios={municipios}
                    puestos={catalogos.puestos}
                    barrios={catalogos.barrios}
                    lideres={supervisor ? catalogos.lideres : []}
                    quien={auth.user.id}
                    registraduriaUrl={app.registraduria_url}
                    onCerrar={cerrar}
                />
            )}
            {accion?.tipo === 'descartar' && (
                <DescartarReferido
                    key={accion.fila.id}
                    fila={accion.fila}
                    onCerrar={cerrar}
                />
            )}
            <Confirmar
                abierto={accion?.tipo === 'restaurar'}
                onCerrar={cerrar}
                titulo="Restaurar registro"
                mensaje={
                    accion?.tipo === 'restaurar'
                        ? `El registro de ${accion.fila.nombre_completo} volverá a contar en informes.`
                        : ''
                }
                textoConfirmar="Restaurar"
                onConfirmar={() =>
                    accion?.tipo === 'restaurar'
                        ? visitar('post', rutaRestaurar.url(accion.fila.id))
                        : false
                }
            />
            <Confirmar
                abierto={accion?.tipo === 'eliminar'}
                onCerrar={cerrar}
                titulo="Eliminar definitivamente"
                mensaje={
                    accion?.tipo === 'eliminar'
                        ? `Se borrará para siempre el registro de ${accion.fila.nombre_completo}. Esta acción no se puede deshacer.`
                        : ''
                }
                textoConfirmar="Eliminar"
                peligro
                onConfirmar={() =>
                    accion?.tipo === 'eliminar'
                        ? visitar('delete', destroy.url(accion.fila.id))
                        : false
                }
            />
        </>
    );
}

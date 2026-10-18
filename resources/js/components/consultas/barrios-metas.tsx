import { Link, router } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { num } from '@/lib/formato';
import { asignaciones as rutaAsignaciones } from '@/routes/consultas';
import { index as listas } from '@/routes/listas';
import type { MetasConsulta } from '@/types/consultas';

type Props = { consultaId: number; metas: MetasConsulta };

/** Una fila de la tabla; `clave` solo identifica la fila en React. */
type Fila = {
    clave: number;
    encuestador_id: number | null;
    barrio_id: number | null;
    meta: string;
};

const META_INICIAL = '30';
let siguiente = 0;
const nuevaClave = () => ++siguiente;

/**
 * Pestaña "Barrios y metas" (RF-CON-05): tabla editable en el navegador que se guarda completa.
 * En el celular cada fila es una tarjeta. Se ofrecen los encuestadores y barrios activos, más
 * los inactivos que ya estén asignados.
 */
export default function BarriosMetas({ consultaId, metas }: Props) {
    const [filas, setFilas] = useState<Fila[]>(() =>
        metas.asignaciones.map((a) => ({
            clave: nuevaClave(),
            encuestador_id: a.encuestador_id,
            barrio_id: a.barrio_id,
            meta: String(a.meta),
        })),
    );
    const [varios, setVarios] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [guardando, setGuardando] = useState(false);

    const asignadosE = new Set(metas.asignaciones.map((a) => a.encuestador_id));
    const asignadosB = new Set(metas.asignaciones.map((a) => a.barrio_id));
    const encuestadores = metas.encuestadores.filter(
        (e) => e.activo || asignadosE.has(e.id),
    );
    const barrios = metas.barrios.filter(
        (b) => b.activo || asignadosB.has(b.id),
    );
    const total = filas.reduce(
        (suma, f) => suma + (Number.parseInt(f.meta, 10) || 0),
        0,
    );

    function cambiar(clave: number, cambios: Partial<Fila>) {
        setFilas((actuales) =>
            actuales.map((f) => (f.clave === clave ? { ...f, ...cambios } : f)),
        );
    }

    function guardar() {
        setError(null);
        router.put(
            rutaAsignaciones.url(consultaId),
            {
                filas: filas.map((f) => ({
                    encuestador_id: f.encuestador_id,
                    barrio_id: f.barrio_id,
                    meta: f.meta.trim() === '' ? null : f.meta.trim(),
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setGuardando(true),
                onError: (errores) =>
                    setError(Object.values(errores)[0] ?? null),
                onFinish: () => setGuardando(false),
            },
        );
    }

    if (metas.barrios.every((b) => !b.activo) && filas.length === 0) {
        return (
            <p className="rounded-tarjeta bg-superficie p-4 text-suave shadow-tarjeta">
                No hay barrios ni veredas en Listas. Cárguelos en{' '}
                <Link href={listas.url()} className="text-primario underline">
                    Listas
                </Link>
                .
            </p>
        );
    }

    return (
        <div className="grid gap-4">
            <p className="text-sm text-suave">
                Cada encuestador solo puede consultar en los barrios que tenga
                asignados, y ve su propio avance frente a la meta.
            </p>

            {filas.length > 0 && (
                <ul className="grid gap-2" aria-label="Asignaciones">
                    {filas.map((f, i) => (
                        <li
                            key={f.clave}
                            className="grid gap-2 rounded-tarjeta bg-superficie p-3 shadow-tarjeta sm:grid-cols-[1fr_1fr_7rem_auto] sm:items-end"
                        >
                            <div className="grid gap-1">
                                <Label htmlFor={`enc-${f.clave}`}>
                                    Encuestador
                                </Label>
                                <NativeSelect
                                    id={`enc-${f.clave}`}
                                    value={f.encuestador_id ?? ''}
                                    onChange={(e) =>
                                        cambiar(f.clave, {
                                            encuestador_id:
                                                Number(e.target.value) || null,
                                        })
                                    }
                                >
                                    <option value="">Elija…</option>
                                    {encuestadores.map((e) => (
                                        <option key={e.id} value={e.id}>
                                            {e.codigo} · {e.nombre}
                                            {e.activo ? '' : ' (inactivo)'}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor={`bar-${f.clave}`}>
                                    Barrio o vereda
                                </Label>
                                <NativeSelect
                                    id={`bar-${f.clave}`}
                                    value={f.barrio_id ?? ''}
                                    onChange={(e) =>
                                        cambiar(f.clave, {
                                            barrio_id:
                                                Number(e.target.value) || null,
                                        })
                                    }
                                >
                                    <option value="">Elija…</option>
                                    {barrios.map((b) => (
                                        <option key={b.id} value={b.id}>
                                            {b.nombre}
                                            {b.activo ? '' : ' (inactivo)'}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor={`meta-${f.clave}`}>Meta</Label>
                                <Input
                                    id={`meta-${f.clave}`}
                                    type="number"
                                    inputMode="numeric"
                                    min={0}
                                    max={5000}
                                    value={f.meta}
                                    onChange={(e) =>
                                        cambiar(f.clave, {
                                            meta: e.target.value,
                                        })
                                    }
                                />
                            </div>
                            <Button
                                variant="outline"
                                aria-label={`Quitar la fila ${i + 1}`}
                                onClick={() =>
                                    setFilas((actuales) =>
                                        actuales.filter(
                                            (x) => x.clave !== f.clave,
                                        ),
                                    )
                                }
                            >
                                <Trash2 aria-hidden />
                                <span className="sm:sr-only">Quitar</span>
                            </Button>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex flex-wrap gap-2">
                <Button
                    variant="outline"
                    onClick={() =>
                        setFilas((actuales) => [
                            ...actuales,
                            {
                                clave: nuevaClave(),
                                encuestador_id: null,
                                barrio_id: null,
                                meta: META_INICIAL,
                            },
                        ])
                    }
                >
                    <Plus aria-hidden /> Agregar fila
                </Button>
                <Button variant="outline" onClick={() => setVarios(true)}>
                    <Plus aria-hidden /> Varios barrios a un encuestador
                </Button>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-tarjeta bg-superficie p-3 shadow-tarjeta">
                <p className="font-semibold">
                    Meta total: {num(total)} consultas
                </p>
                <Button
                    className="bg-consulta text-white hover:bg-consulta/90"
                    onClick={guardar}
                    disabled={guardando}
                >
                    {guardando && <Spinner />}
                    Guardar asignaciones
                </Button>
            </div>
            {error && (
                <p role="alert" className="text-sm text-peligro">
                    {error}
                </p>
            )}

            {varios && (
                <AsignarVarios
                    metas={metas}
                    onCerrar={() => setVarios(false)}
                    onAgregar={(nuevas) =>
                        setFilas((actuales) => [...actuales, ...nuevas])
                    }
                />
            )}
        </div>
    );
}

type PropsVarios = {
    metas: MetasConsulta;
    onCerrar: () => void;
    onAgregar: (filas: Fila[]) => void;
};

/** Modal "Asignar varios barrios": un encuestador, una meta por barrio y los barrios activos. */
function AsignarVarios({ metas, onCerrar, onAgregar }: PropsVarios) {
    const [encuestador, setEncuestador] = useState<number | null>(null);
    const [meta, setMeta] = useState(META_INICIAL);
    const [elegidos, setElegidos] = useState<Set<number>>(new Set());
    const activos = metas.barrios.filter((b) => b.activo);

    function agregar() {
        onAgregar(
            [...elegidos].map((barrio) => ({
                clave: nuevaClave(),
                encuestador_id: encuestador,
                barrio_id: barrio,
                meta,
            })),
        );
        onCerrar();
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Asignar varios barrios"
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        onClick={agregar}
                        disabled={encuestador === null || elegidos.size === 0}
                    >
                        Agregar {elegidos.size > 0 ? `(${elegidos.size})` : ''}
                    </Button>
                </>
            }
        >
            <div className="grid gap-4">
                <div className="grid gap-1">
                    <Label htmlFor="varios-encuestador">Encuestador</Label>
                    <NativeSelect
                        id="varios-encuestador"
                        value={encuestador ?? ''}
                        onChange={(e) =>
                            setEncuestador(Number(e.target.value) || null)
                        }
                    >
                        <option value="">Elija…</option>
                        {metas.encuestadores
                            .filter((e) => e.activo)
                            .map((e) => (
                                <option key={e.id} value={e.id}>
                                    {e.codigo} · {e.nombre}
                                </option>
                            ))}
                    </NativeSelect>
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="varios-meta">Meta por barrio</Label>
                    <Input
                        id="varios-meta"
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={5000}
                        value={meta}
                        onChange={(e) => setMeta(e.target.value)}
                    />
                </div>
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-semibold">
                        Barrios y veredas
                    </legend>
                    <div className="grid max-h-72 gap-1 overflow-y-auto sm:grid-cols-2">
                        {activos.map((b) => (
                            <label
                                key={b.id}
                                className="flex min-h-11 items-center gap-2 rounded-lg px-2 hover:bg-neutro-fondo"
                            >
                                <Checkbox
                                    checked={elegidos.has(b.id)}
                                    onCheckedChange={(marcado) =>
                                        setElegidos((previos) => {
                                            const nuevos = new Set(previos);
                                            if (marcado === true) {
                                                nuevos.add(b.id);
                                            } else {
                                                nuevos.delete(b.id);
                                            }

                                            return nuevos;
                                        })
                                    }
                                />
                                {b.nombre}
                            </label>
                        ))}
                    </div>
                </fieldset>
            </div>
        </Modal>
    );
}

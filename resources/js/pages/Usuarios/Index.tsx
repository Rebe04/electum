import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import BotonDescarga from '@/components/boton-descarga';
import Confirmar from '@/components/confirmar';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import CargaMasiva from '@/components/usuarios/carga-masiva';
import FilaUsuario from '@/components/usuarios/fila-usuario';
import FichaLiderModal, {
    recargarFicha,
} from '@/components/usuarios/ficha-lider';
import FormUsuario, { ROLES } from '@/components/usuarios/form-usuario';
import { num } from '@/lib/formato';
import {
    cerrarSesiones,
    estado,
    exportar,
    index,
    restablecer,
} from '@/routes/usuarios';
import type { MunicipioOpcion } from '@/types/listas';
import type {
    CatalogosFicha,
    CoordinadorOpcion,
    FichaLider,
    FiltrosUsuarios,
    FilaUsuario as Fila,
    RolUsuario,
} from '@/types/usuarios';

type Props = {
    filas: Fila[];
    filtros: FiltrosUsuarios;
    /** Siguiente código sugerido por rol (solo admin). */
    siguiente: Record<RolUsuario, string> | null;
    coordinadores: CoordinadorOpcion[];
    /** RF-FIC-02: llegan con la recarga parcial que abre una ficha. */
    ficha?: FichaLider;
    catalogosFicha?: CatalogosFicha;
    municipios?: MunicipioOpcion[];
};

/** Lo último que llegó de la ficha abierta: guardar o cambiar la foto devuelve la página sin ella. */
type FichaAbierta = {
    id: number;
    ficha: FichaLider | null;
    catalogos: CatalogosFicha | null;
};

type Accion =
    | { tipo: 'crear' }
    | { tipo: 'carga' }
    | { tipo: 'editar' | 'restablecer' | 'estado'; fila: Fila };

/** Espera de la búsqueda mientras se escribe (doc 06 §5). */
const ESPERA_BUSQUEDA = 300;

/** Filtros en la URL; los vacíos no se envían. */
function filtrar(filtros: FiltrosUsuarios): void {
    router.get(
        index.url(),
        {
            ...(filtros.q && { q: filtros.q }),
            ...(filtros.rol && { rol: filtros.rol }),
            ...(filtros.coordinador !== null && {
                coordinador: filtros.coordinador,
            }),
            ...(filtros.activo && { activo: '1' }),
            ...(filtros.pendientes && { pendientes: '1' }),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

// RF-USU-02…07 · doc 06 §5.7. El admin gestiona a todos; el coordinador ve "Mis líderes" y solo
// restablece sus claves; el candidato ve como el admin, sin cambiar nada (RF-CAN-02). Los botones
// de cada fila son los que permite el servidor (`puede`).
export default function UsuariosIndex({
    filas,
    filtros,
    siguiente,
    coordinadores,
    ficha,
    catalogosFicha,
    municipios,
}: Props) {
    const { can } = usePage().props.auth;
    const esAdmin = can.administrar === true;
    // Admin y candidato: toda la campaña, con filtros (el candidato sin acciones).
    const veTodo = can['ver-todo'] === true;
    const lectura = can['solo-lectura'] === true;
    const [abierta, setAbierta] = useState<FichaAbierta | null>(null);

    // Se guarda lo que llega de la ficha abierta (ajuste de estado durante el render).
    if (
        abierta &&
        ficha?.id === abierta.id &&
        (ficha !== abierta.ficha ||
            (catalogosFicha !== undefined &&
                catalogosFicha !== abierta.catalogos))
    ) {
        setAbierta({
            id: abierta.id,
            ficha,
            catalogos: catalogosFicha ?? abierta.catalogos,
        });
    }

    function abrirFicha(fila: Fila) {
        setAbierta({ id: fila.id, ficha: null, catalogos: null });
        recargarFicha(fila.id);
    }
    const [accion, setAccion] = useState<Accion | null>(null);
    const [q, setQ] = useState(filtros.q);
    const [ocupado, setOcupado] = useState(false);
    const cerrar = () => setAccion(null);

    useEffect(() => {
        if (q === filtros.q) {
            return;
        }

        const espera = setTimeout(
            () => filtrar({ ...filtros, q }),
            ESPERA_BUSQUEDA,
        );

        return () => clearTimeout(espera);
    }, [q, filtros]);

    function cerrarSesionesDe(fila: Fila) {
        router.post(
            cerrarSesiones.url(fila.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setOcupado(true),
                onFinish: () => setOcupado(false),
            },
        );
    }

    /** RF-USU-09: activa o desactiva a otro administrador; al desactivarlo pierde sus sesiones. */
    function cambiarEstado(fila: Fila) {
        return new Promise<boolean>((resolve) => {
            router.put(
                estado.url(fila.id),
                { activo: !fila.activo },
                { preserveScroll: true, onFinish: () => resolve(true) },
            );
        });
    }

    /** Las credenciales nuevas llegan en el flash y las muestra el layout (MostrarClave). */
    function restablecerClave(fila: Fila) {
        return new Promise<boolean>((resolve) => {
            router.post(
                restablecer.url(fila.id),
                {},
                { preserveScroll: true, onFinish: () => resolve(true) },
            );
        });
    }

    return (
        <>
            <Head title={veTodo ? 'Usuarios' : 'Mis líderes'} />

            <div className="grid gap-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="font-semibold">
                            {veTodo ? 'Usuarios' : 'Mis líderes'}
                        </h1>
                        <p className="text-suave">{`${num(filas.length)} en la lista`}</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <BotonDescarga href={exportar.url()}>
                            Exportar fichas (Excel)
                        </BotonDescarga>
                        {esAdmin && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setAccion({ tipo: 'carga' })}
                                >
                                    Carga masiva
                                </Button>
                                <Button
                                    onClick={() => {
                                        setAccion({ tipo: 'crear' });
                                        // RF-USU-03: el líder y el coordinador se crean con su ficha.
                                        router.reload({
                                            only: [
                                                'catalogosFicha',
                                                'municipios',
                                            ],
                                        });
                                    }}
                                >
                                    + Nuevo usuario
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                {veTodo && (
                    <div className="grid gap-3 rounded-tarjeta bg-superficie p-4 shadow-tarjeta sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto_auto] lg:items-end">
                        <div className="grid gap-1.5">
                            <Label htmlFor="filtro-q">Buscar</Label>
                            <Input
                                id="filtro-q"
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Código, nombre o usuario"
                                autoComplete="off"
                            />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="filtro-rol">Rol</Label>
                            <NativeSelect
                                id="filtro-rol"
                                value={filtros.rol ?? ''}
                                onChange={(e) =>
                                    filtrar({
                                        ...filtros,
                                        q,
                                        rol: (e.target.value ||
                                            null) as RolUsuario | null,
                                    })
                                }
                            >
                                <option value="">Todos</option>
                                {ROLES.map((r) => (
                                    <option key={r.valor} value={r.valor}>
                                        {r.etiqueta}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="filtro-coordinador">
                                Coordinador
                            </Label>
                            <NativeSelect
                                id="filtro-coordinador"
                                value={filtros.coordinador ?? ''}
                                onChange={(e) => {
                                    const valor = e.target.value;

                                    filtrar({
                                        ...filtros,
                                        q,
                                        coordinador:
                                            valor === ''
                                                ? null
                                                : valor === 'ninguno'
                                                  ? 'ninguno'
                                                  : Number(valor),
                                    });
                                }}
                            >
                                <option value="">Todos</option>
                                <option value="ninguno">
                                    Líderes sin coordinador
                                </option>
                                {coordinadores.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {`${c.codigo} · ${c.nombre}${c.activo ? '' : ' (inactivo)'}`}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="flex min-h-[46px] items-center gap-3">
                            <Checkbox
                                id="filtro-activo"
                                checked={filtros.activo}
                                onCheckedChange={(valor) =>
                                    filtrar({
                                        ...filtros,
                                        q,
                                        activo: valor === true,
                                    })
                                }
                            />
                            <Label
                                htmlFor="filtro-activo"
                                className="font-normal"
                            >
                                Solo activos
                            </Label>
                        </div>
                        <div className="flex min-h-[46px] items-center gap-3">
                            <Checkbox
                                id="filtro-ficha"
                                checked={filtros.pendientes}
                                onCheckedChange={(valor) =>
                                    filtrar({
                                        ...filtros,
                                        q,
                                        pendientes: valor === true,
                                    })
                                }
                            />
                            <Label
                                htmlFor="filtro-ficha"
                                className="font-normal"
                            >
                                Solo fichas pendientes
                            </Label>
                        </div>
                    </div>
                )}

                {filas.length === 0 ? (
                    <p className="rounded-tarjeta bg-superficie p-6 text-center text-suave shadow-tarjeta">
                        {veTodo
                            ? 'No hay usuarios con estos filtros.'
                            : 'Aún no tiene líderes asignados.'}
                    </p>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-2">
                        {filas.map((fila) => (
                            <FilaUsuario
                                key={fila.id}
                                fila={fila}
                                conCoordinador={veTodo}
                                acciones={
                                    <>
                                        {fila.puede.ficha && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Ficha de ${fila.codigo}`}
                                                onClick={() => abrirFicha(fila)}
                                            >
                                                {fila.ficha_pendiente &&
                                                !lectura
                                                    ? 'Completar ficha'
                                                    : 'Ficha'}
                                            </Button>
                                        )}
                                        {fila.puede.editar && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Editar ${fila.codigo}`}
                                                onClick={() =>
                                                    setAccion({
                                                        tipo: 'editar',
                                                        fila,
                                                    })
                                                }
                                            >
                                                Editar
                                            </Button>
                                        )}
                                        {fila.puede.restablecer && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Restablecer contraseña de ${fila.codigo}`}
                                                onClick={() =>
                                                    setAccion({
                                                        tipo: 'restablecer',
                                                        fila,
                                                    })
                                                }
                                            >
                                                Restablecer contraseña
                                            </Button>
                                        )}
                                        {fila.puede.estado && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`${fila.activo ? 'Desactivar' : 'Activar'} a ${fila.codigo}`}
                                                onClick={() =>
                                                    setAccion({
                                                        tipo: 'estado',
                                                        fila,
                                                    })
                                                }
                                            >
                                                {fila.activo
                                                    ? 'Desactivar'
                                                    : 'Activar'}
                                            </Button>
                                        )}
                                        {fila.puede.cerrar_sesiones && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                aria-label={`Cerrar sesiones de ${fila.codigo}`}
                                                disabled={ocupado}
                                                onClick={() =>
                                                    cerrarSesionesDe(fila)
                                                }
                                            >
                                                Cerrar sesiones
                                            </Button>
                                        )}
                                    </>
                                }
                            />
                        ))}
                    </ul>
                )}
            </div>

            {(accion?.tipo === 'crear' || accion?.tipo === 'editar') && (
                <FormUsuario
                    key={accion.tipo === 'editar' ? accion.fila.id : 'nuevo'}
                    usuario={accion.tipo === 'editar' ? accion.fila : null}
                    siguiente={siguiente}
                    coordinadores={coordinadores}
                    catalogos={catalogosFicha}
                    municipios={municipios}
                    onCerrar={cerrar}
                />
            )}
            {accion?.tipo === 'carga' && <CargaMasiva onCerrar={cerrar} />}
            {abierta?.ficha && abierta.catalogos && (
                <FichaLiderModal
                    key={abierta.id}
                    ficha={abierta.ficha}
                    catalogos={abierta.catalogos}
                    municipios={municipios}
                    lectura={lectura}
                    onCerrar={() => setAbierta(null)}
                />
            )}
            <Confirmar
                abierto={accion?.tipo === 'restablecer'}
                onCerrar={cerrar}
                titulo="Restablecer contraseña"
                mensaje={
                    accion?.tipo === 'restablecer'
                        ? `Se generará una contraseña temporal para ${accion.fila.codigo} · ${accion.fila.nombre} y se cerrarán sus sesiones abiertas.`
                        : ''
                }
                textoConfirmar="Restablecer"
                onConfirmar={() =>
                    accion?.tipo === 'restablecer'
                        ? restablecerClave(accion.fila)
                        : false
                }
            />
            <Confirmar
                abierto={accion?.tipo === 'estado'}
                onCerrar={cerrar}
                titulo={
                    accion?.tipo === 'estado' && !accion.fila.activo
                        ? 'Activar administrador'
                        : 'Desactivar administrador'
                }
                mensaje={
                    accion?.tipo === 'estado'
                        ? accion.fila.activo
                            ? `${accion.fila.codigo} · ${accion.fila.nombre} ya no podrá ingresar y se cerrarán sus sesiones abiertas.`
                            : `${accion.fila.codigo} · ${accion.fila.nombre} podrá volver a ingresar con su contraseña.`
                        : ''
                }
                textoConfirmar={
                    accion?.tipo === 'estado' && !accion.fila.activo
                        ? 'Activar'
                        : 'Desactivar'
                }
                onConfirmar={() =>
                    accion?.tipo === 'estado'
                        ? cambiarEstado(accion.fila)
                        : false
                }
            />
        </>
    );
}

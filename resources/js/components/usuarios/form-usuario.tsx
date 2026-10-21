import { useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import SelectorBarrio from '@/components/referidos/selector-barrio';
import SelectorLugar from '@/components/referidos/selector-lugar';
import AutorizacionLider from '@/components/usuarios/autorizacion-lider';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/usuarios';
import type { MunicipioOpcion } from '@/types/listas';
import { ROLES_CON_FICHA } from '@/types/usuarios';
import type {
    CatalogosFicha,
    CoordinadorOpcion,
    FilaUsuario,
    RolUsuario,
} from '@/types/usuarios';

export const ROLES: { valor: RolUsuario; etiqueta: string }[] = [
    { valor: 'lider', etiqueta: 'Líder' },
    { valor: 'coordinador', etiqueta: 'Coordinador' },
    { valor: 'encuestador', etiqueta: 'Encuestador' },
    { valor: 'almacenista', etiqueta: 'Almacenista' },
    { valor: 'coordinador_agenda', etiqueta: 'Coordinador de agenda' },
    { valor: 'candidato', etiqueta: 'Candidato (solo consulta)' },
    { valor: 'admin', etiqueta: 'Administrador' },
];

type Props = {
    /** Usuario que se edita; `null` para crear. */
    usuario: FilaUsuario | null;
    /** Siguiente código por rol: placeholder del campo Código al crear. */
    siguiente: Record<RolUsuario, string> | null;
    coordinadores: CoordinadorOpcion[];
    /** Opciones de la ficha (al crear un líder o coordinador); llegan con una recarga parcial. */
    catalogos?: CatalogosFicha;
    municipios?: MunicipioOpcion[];
    onCerrar: () => void;
};

/** Campos de la ficha que se envían al crear un líder o coordinador (RF-USU-03). */
const CAMPOS_FICHA = [
    'cedula',
    'municipio_id',
    'puesto_id',
    'puesto_texto',
    'mesa',
    'barrio_id',
    'barrio_texto',
    'autorizacion_datos',
] as const;

/**
 * Crear (RF-USU-03) o editar (RF-USU-05) un usuario. Al crear un líder o coordinador se piden
 * también los datos de su ficha (RF-FIC-03), salvo la foto.
 */
export default function FormUsuario({
    usuario,
    siguiente,
    coordinadores,
    catalogos,
    municipios,
    onCerrar,
}: Props) {
    const { app } = usePage().props;
    const creando = usuario === null;
    // La fila trae el código del coordinador; el formulario envía su id.
    const coordinadorActual = coordinadores.find(
        (c) => c.codigo === usuario?.coordinador?.codigo,
    );
    const form = useForm({
        rol: usuario?.rol ?? ('lider' as RolUsuario),
        nombre: usuario?.nombre ?? '',
        codigo: usuario?.codigo ?? '',
        telefono: usuario?.telefono ?? '',
        correo: usuario?.correo ?? '',
        coordinador_id: coordinadorActual ? String(coordinadorActual.id) : '',
        activo: usuario?.activo ?? true,
        cedula: '',
        municipio_id: null as number | null,
        puesto_id: null as number | null,
        puesto_texto: '',
        mesa: '',
        barrio_id: null as number | null,
        barrio_texto: '',
        autorizacion_datos: false,
    });
    const conFicha = creando && ROLES_CON_FICHA.includes(form.data.rol);
    // El municipio empieza en el de la campaña cuando llegan las opciones de la ficha.
    const municipio =
        form.data.municipio_id ?? catalogos?.municipio_predeterminado ?? null;
    // Solo coordinadores activos; el actual se deja ver aunque esté inactivo.
    const opciones = coordinadores.filter(
        (c) =>
            c.id !== usuario?.id &&
            (c.activo || c.id === coordinadorActual?.id),
    );
    const id = creando ? 'nuevo-usuario' : `editar-usuario-${usuario.id}`;

    function guardar(e: FormEvent) {
        e.preventDefault();
        const opcionesVisita = { preserveScroll: true, onSuccess: onCerrar };

        if (creando) {
            // Sin ficha (admin, encuestador, almacenista, coordinador de agenda, candidato) sus campos no se envían.
            form.transform((datos) =>
                conFicha
                    ? { ...datos, municipio_id: municipio }
                    : Object.fromEntries(
                          Object.entries(datos).filter(
                              ([campo]) =>
                                  !(CAMPOS_FICHA as readonly string[]).includes(
                                      campo,
                                  ),
                          ),
                      ),
            );
            form.post(store.url(), opcionesVisita);
        } else {
            form.put(update.url(usuario.id), opcionesVisita);
        }
    }

    return (
        <Modal
            abierto
            amplio={conFicha}
            onCerrar={onCerrar}
            titulo={creando ? 'Nuevo usuario' : `Editar ${usuario.codigo}`}
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button type="submit" form={id} disabled={form.processing}>
                        {form.processing && <Spinner />}
                        {creando ? 'Crear usuario' : 'Guardar cambios'}
                    </Button>
                </>
            }
        >
            <form
                id={id}
                onSubmit={guardar}
                className="grid gap-3 sm:grid-cols-2"
            >
                <Campo
                    id={`${id}-rol`}
                    etiqueta="Rol"
                    error={form.errors.rol}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <NativeSelect
                            {...control}
                            value={form.data.rol}
                            onChange={(e) =>
                                form.setData(
                                    'rol',
                                    e.target.value as RolUsuario,
                                )
                            }
                        >
                            {ROLES.map((r) => (
                                <option key={r.valor} value={r.valor}>
                                    {r.etiqueta}
                                </option>
                            ))}
                        </NativeSelect>
                    )}
                </Campo>
                <Campo
                    id={`${id}-nombre`}
                    etiqueta="Nombre completo"
                    error={form.errors.nombre}
                    className="sm:col-span-2"
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.nombre}
                            onChange={(e) =>
                                form.setData('nombre', e.target.value)
                            }
                            required
                            minLength={conFicha ? 5 : 3}
                            maxLength={100}
                            autoComplete="off"
                            autoFocus
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-codigo`}
                    etiqueta={
                        creando ? 'Código (vacío = automático)' : 'Código'
                    }
                    nota={
                        creando
                            ? 'El código también será el usuario para ingresar.'
                            : 'El usuario para ingresar no cambia.'
                    }
                    error={form.errors.codigo}
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.codigo}
                            onChange={(e) =>
                                form.setData(
                                    'codigo',
                                    e.target.value.toUpperCase(),
                                )
                            }
                            placeholder={
                                creando ? siguiente?.[form.data.rol] : undefined
                            }
                            required={!creando}
                            maxLength={20}
                            autoCapitalize="characters"
                            autoComplete="off"
                        />
                    )}
                </Campo>
                <Campo
                    id={`${id}-telefono`}
                    etiqueta="Teléfono"
                    opcional={!conFicha}
                    error={form.errors.telefono}
                    className="content-start"
                >
                    {(control) => (
                        <Input
                            {...control}
                            type="tel"
                            inputMode="tel"
                            value={form.data.telefono}
                            onChange={(e) =>
                                form.setData('telefono', e.target.value)
                            }
                            required={conFicha}
                            autoComplete="off"
                        />
                    )}
                </Campo>
                {(form.data.rol === 'coordinador_agenda' ||
                    form.data.rol === 'candidato') && (
                    <Campo
                        id={`${id}-correo`}
                        etiqueta="Correo"
                        opcional
                        nota="Para los recordatorios de la agenda."
                        error={form.errors.correo}
                        className="content-start"
                    >
                        {(control) => (
                            <Input
                                {...control}
                                type="email"
                                inputMode="email"
                                value={form.data.correo}
                                onChange={(e) =>
                                    form.setData('correo', e.target.value)
                                }
                                maxLength={120}
                                autoComplete="off"
                            />
                        )}
                    </Campo>
                )}
                {form.data.rol === 'lider' && (
                    <Campo
                        id={`${id}-coordinador`}
                        etiqueta="Coordinador asignado"
                        error={form.errors.coordinador_id}
                        className="sm:col-span-2"
                    >
                        {(control) => (
                            <NativeSelect
                                {...control}
                                value={form.data.coordinador_id}
                                onChange={(e) =>
                                    form.setData(
                                        'coordinador_id',
                                        e.target.value,
                                    )
                                }
                            >
                                <option value="">Sin coordinador</option>
                                {opciones.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {`${c.codigo} · ${c.nombre}${c.activo ? '' : ' (inactivo)'}`}
                                    </option>
                                ))}
                            </NativeSelect>
                        )}
                    </Campo>
                )}
                {conFicha && (
                    <section
                        aria-labelledby={`${id}-ficha`}
                        className="grid gap-3 border-t border-borde pt-3 sm:col-span-2 sm:grid-cols-2"
                    >
                        <div className="sm:col-span-2">
                            <h3 id={`${id}-ficha`} className="font-semibold">
                                Datos de la ficha
                            </h3>
                            <p className="text-sm text-suave">
                                La foto se agrega después desde la ficha.
                            </p>
                        </div>
                        {catalogos === undefined ? (
                            <p className="flex items-center gap-2 text-sm text-suave sm:col-span-2">
                                <Spinner />
                                Cargando puestos y barrios…
                            </p>
                        ) : (
                            <>
                                <Campo
                                    id={`${id}-cedula`}
                                    etiqueta="Cédula"
                                    error={form.errors.cedula}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            value={form.data.cedula}
                                            onChange={(e) =>
                                                form.setData(
                                                    'cedula',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            inputMode="numeric"
                                            autoComplete="off"
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id={`${id}-mesa`}
                                    etiqueta="Mesa"
                                    error={form.errors.mesa}
                                >
                                    {(control) => (
                                        <Input
                                            {...control}
                                            value={form.data.mesa}
                                            onChange={(e) =>
                                                form.setData(
                                                    'mesa',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                            inputMode="numeric"
                                            maxLength={10}
                                            autoComplete="off"
                                        />
                                    )}
                                </Campo>
                                <div className="grid gap-3 sm:col-span-2">
                                    <SelectorLugar
                                        id={`${id}-lugar`}
                                        municipios={municipios}
                                        puestos={catalogos.puestos}
                                        valor={{
                                            municipio_id: municipio,
                                            puesto_id: form.data.puesto_id,
                                            puesto_texto:
                                                form.data.puesto_texto,
                                        }}
                                        // El barrio es del municipio de votación: al cambiar de municipio se borra.
                                        onCambiar={(lugar) =>
                                            form.setData((datos) => ({
                                                ...datos,
                                                ...lugar,
                                                ...(lugar.municipio_id ===
                                                municipio
                                                    ? {}
                                                    : {
                                                          barrio_id: null,
                                                          barrio_texto: '',
                                                      }),
                                            }))
                                        }
                                        errores={form.errors}
                                    />
                                </div>
                                <div className="grid sm:col-span-2">
                                    <SelectorBarrio
                                        id={`${id}-barrio`}
                                        barrios={catalogos.barrios}
                                        municipioId={municipio}
                                        valor={{
                                            barrio_id: form.data.barrio_id,
                                            barrio_texto:
                                                form.data.barrio_texto,
                                        }}
                                        onCambiar={(barrio) =>
                                            form.setData((datos) => ({
                                                ...datos,
                                                ...barrio,
                                            }))
                                        }
                                        errores={form.errors}
                                    />
                                </div>
                                {app.autorizacion_datos && (
                                    <AutorizacionLider
                                        id={`${id}-autorizacion`}
                                        marcada={form.data.autorizacion_datos}
                                        onCambiar={(marcada) =>
                                            form.setData(
                                                'autorizacion_datos',
                                                marcada,
                                            )
                                        }
                                        error={form.errors.autorizacion_datos}
                                    />
                                )}
                            </>
                        )}
                    </section>
                )}
                {!creando && (
                    <div className="grid gap-1.5 sm:col-span-2">
                        <div className="flex min-h-11 items-center gap-3">
                            <Checkbox
                                id={`${id}-activo`}
                                checked={form.data.activo}
                                onCheckedChange={(valor) =>
                                    form.setData('activo', valor === true)
                                }
                                aria-invalid={
                                    form.errors.activo ? true : undefined
                                }
                            />
                            <Label
                                htmlFor={`${id}-activo`}
                                className="font-normal"
                            >
                                Usuario activo (desmarque para bloquear el
                                acceso)
                            </Label>
                        </div>
                        {form.errors.activo && (
                            <p role="alert" className="text-sm text-peligro">
                                {form.errors.activo}
                            </p>
                        )}
                    </div>
                )}
            </form>
        </Modal>
    );
}

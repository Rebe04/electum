import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import { store, update } from '@/routes/usuarios';
import type {
    CoordinadorOpcion,
    FilaUsuario,
    RolUsuario,
} from '@/types/usuarios';

export const ROLES: { valor: RolUsuario; etiqueta: string }[] = [
    { valor: 'lider', etiqueta: 'Líder' },
    { valor: 'coordinador', etiqueta: 'Coordinador' },
    { valor: 'encuestador', etiqueta: 'Encuestador' },
    { valor: 'admin', etiqueta: 'Administrador' },
];

type Props = {
    /** Usuario que se edita; `null` para crear. */
    usuario: FilaUsuario | null;
    /** Siguiente código por rol: placeholder del campo Código al crear. */
    siguiente: Record<RolUsuario, string> | null;
    coordinadores: CoordinadorOpcion[];
    onCerrar: () => void;
};

/** Crear (RF-USU-03) o editar (RF-USU-05) un usuario. */
export default function FormUsuario({
    usuario,
    siguiente,
    coordinadores,
    onCerrar,
}: Props) {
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
        coordinador_id: coordinadorActual ? String(coordinadorActual.id) : '',
        activo: usuario?.activo ?? true,
    });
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
            form.post(store.url(), opcionesVisita);
        } else {
            form.put(update.url(usuario.id), opcionesVisita);
        }
    }

    return (
        <Modal
            abierto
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
            <form id={id} onSubmit={guardar} className="grid gap-3">
                <Campo id={`${id}-rol`} etiqueta="Rol" error={form.errors.rol}>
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
                >
                    {(control) => (
                        <Input
                            {...control}
                            value={form.data.nombre}
                            onChange={(e) =>
                                form.setData('nombre', e.target.value)
                            }
                            required
                            minLength={3}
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
                    opcional
                    error={form.errors.telefono}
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
                            autoComplete="off"
                        />
                    )}
                </Campo>
                {form.data.rol === 'lider' && (
                    <Campo
                        id={`${id}-coordinador`}
                        etiqueta="Coordinador asignado"
                        error={form.errors.coordinador_id}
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
                {!creando && (
                    <div className="grid gap-1.5">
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

import { router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Confirmar from '@/components/confirmar';
import Modal from '@/components/modal';
import SelectorBarrio from '@/components/referidos/selector-barrio';
import AutorizacionLider from '@/components/usuarios/autorizacion-lider';
import SelectorLugar from '@/components/referidos/selector-lugar';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { mostrarAviso } from '@/lib/avisos';
import { fechaAnio2, fechaCorta, num } from '@/lib/formato';
import { iniciales, prepararFoto } from '@/lib/fotos';
import { cn } from '@/lib/utils';
import { update } from '@/routes/fichas';
import { destroy, show, store } from '@/routes/fichas/foto';
import type { MunicipioOpcion } from '@/types/listas';
import { ROLES_QUE_REGISTRAN } from '@/types/usuarios';
import type { CatalogosFicha, FichaLider } from '@/types/usuarios';

/** Lo que pide la ficha al recargarse (RF-FIC-02). */
export const PARCIAL_FICHA = ['ficha', 'catalogosFicha', 'municipios'];

/** Reducción en el navegador (RF-FIC-04): 720 px de lado mayor, JPEG 0,82. */
const LADO_FOTO = 720;
const CALIDAD_FOTO = 0.82;

type Props = {
    ficha: FichaLider;
    catalogos: CatalogosFicha;
    municipios: MunicipioOpcion[] | undefined;
    /** El candidato la ve sin cambiar nada (RF-CAN-02): datos como texto, sin foto ni guardar. */
    lectura?: boolean;
    onCerrar: () => void;
};

type Datos = {
    nombre: string;
    telefono: string;
    cedula: string;
    municipio_id: number | null;
    puesto_id: number | null;
    puesto_texto: string;
    mesa: string;
    barrio_id: number | null;
    barrio_texto: string;
    autorizacion_datos: boolean;
};

/** Vuelve a pedir la ficha (tras guardar o cambiar la foto, la respuesta no la trae). */
export function recargarFicha(id: number) {
    router.reload({ only: PARCIAL_FICHA, data: { ficha: id } });
}

/** Los datos de la ficha como texto, para quien solo la consulta (RF-FIC-02). */
function DatosFicha({ ficha }: { ficha: FichaLider }) {
    const { app } = usePage().props;
    const datos: [string, string][] = [
        ['Cédula', ficha.cedula ?? '—'],
        ['Teléfono', ficha.telefono ?? '—'],
        ['Municipio de votación', ficha.municipio ?? '—'],
        ['Puesto', ficha.puesto ?? ficha.puesto_texto ?? '—'],
        ['Mesa', ficha.mesa ?? '—'],
        ['Barrio / vereda', ficha.barrio ?? ficha.barrio_texto ?? '—'],
        ['Estado', ficha.activo ? 'Activo' : 'Inactivo'],
    ];

    if (app.autorizacion_datos) {
        datos.push([
            'Autorización de datos',
            ficha.autorizacion_datos ? 'Sí' : 'No',
        ]);
    }

    return (
        <dl className="grid gap-3 sm:grid-cols-2">
            {datos.map(([etiqueta, valor]) => (
                <div key={etiqueta} className="grid gap-0.5">
                    <dt className="text-sm text-suave">{etiqueta}</dt>
                    <dd className="font-semibold break-words">{valor}</dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Ficha del líder o coordinador (RF-FIC-02…04): foto (o iniciales), cifras de sus registros, aviso
 * si su cédula figura como referido y el formulario. La foto se reduce en el navegador y se pide
 * con un número de versión para ver la nueva al cambiarla (el servidor no la deja en caché).
 */
export default function FichaLiderModal({
    ficha,
    catalogos,
    municipios,
    lectura = false,
    onCerrar,
}: Props) {
    const { app } = usePage().props;
    const camara = useRef<HTMLInputElement>(null);
    const [version, setVersion] = useState(0);
    const [subiendo, setSubiendo] = useState(false);
    const [quitar, setQuitar] = useState(false);
    const form = useForm<Datos>({
        nombre: ficha.nombre,
        telefono: ficha.telefono ?? '',
        cedula: ficha.cedula ?? '',
        municipio_id: ficha.municipio_id ?? catalogos.municipio_predeterminado,
        puesto_id: ficha.puesto_id,
        puesto_texto: ficha.puesto_texto ?? '',
        mesa: ficha.mesa ?? '',
        barrio_id: ficha.barrio_id,
        barrio_texto: ficha.barrio_texto ?? '',
        autorizacion_datos: ficha.autorizacion_datos,
    });
    const id = `ficha-${ficha.id}`;
    // El barrio guardado se ofrece aunque ya no esté activo (la lista solo trae los activos).
    const barrioActual =
        ficha.barrio_id === null
            ? null
            : { id: ficha.barrio_id, nombre: ficha.barrio ?? '' };
    const { estadisticas: cifras } = ficha;
    // Agenda, almacén y encuestas no registran personas: sin cifras de registros (RF-FIC-02).
    const registra = ROLES_QUE_REGISTRAN.includes(ficha.rol);

    async function subirFoto(archivo: File | undefined) {
        if (!archivo) {
            return;
        }

        try {
            setSubiendo(true);
            const foto = await prepararFoto(archivo, LADO_FOTO, CALIDAD_FOTO);

            router.post(
                store.url(ficha.id),
                { foto: new File([foto], 'foto.jpg', { type: 'image/jpeg' }) },
                {
                    forceFormData: true,
                    preserveScroll: true,
                    preserveState: true,
                    onSuccess: () => {
                        setVersion((v) => v + 1);
                        recargarFicha(ficha.id);
                    },
                    onError: (errores) => {
                        const [mensaje] = Object.values(errores);

                        if (mensaje) {
                            mostrarAviso({ tipo: 'error', mensaje });
                        }
                    },
                    onFinish: () => setSubiendo(false),
                },
            );
        } catch (error) {
            setSubiendo(false);
            mostrarAviso({ tipo: 'error', mensaje: (error as Error).message });
        } finally {
            if (camara.current) {
                camara.current.value = '';
            }
        }
    }

    function guardar(e: FormEvent) {
        e.preventDefault();
        form.put(update.url(ficha.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => recargarFicha(ficha.id),
        });
    }

    return (
        <>
            <Modal
                abierto
                amplio
                onCerrar={onCerrar}
                titulo={`Ficha de ${ficha.rol_etiqueta.toLowerCase()}`}
                acciones={
                    <>
                        <Button variant="outline" onClick={onCerrar}>
                            Cerrar
                        </Button>
                        {!lectura && (
                            <Button
                                type="submit"
                                form={`${id}-form`}
                                disabled={form.processing}
                            >
                                {form.processing && <Spinner />}
                                Guardar ficha
                            </Button>
                        )}
                    </>
                }
            >
                <div className="grid gap-4">
                    <div className="flex flex-wrap items-center gap-4">
                        {ficha.tiene_foto ? (
                            <img
                                src={show.url(ficha.id, {
                                    query: { v: version },
                                })}
                                alt={`Foto de ${ficha.nombre}`}
                                className="size-[104px] rounded-full object-cover"
                            />
                        ) : (
                            <div
                                aria-hidden="true"
                                className="flex size-[104px] items-center justify-center rounded-full bg-info-fondo font-display text-3xl font-semibold text-info"
                            >
                                {iniciales(ficha.nombre)}
                            </div>
                        )}
                        <div className="grid gap-1">
                            <p className="font-semibold">{`${ficha.codigo} · ${ficha.nombre}`}</p>
                            <p className="text-sm text-suave">
                                {ficha.rol_etiqueta}
                                {ficha.coordinador &&
                                    ` · Coordinador: ${ficha.coordinador.codigo} · ${ficha.coordinador.nombre}`}
                            </p>
                            {!lectura && (
                                <div className="flex flex-wrap gap-2">
                                    <input
                                        ref={camara}
                                        id={`${id}-foto`}
                                        type="file"
                                        accept="image/*"
                                        capture="user"
                                        className="sr-only"
                                        onChange={(e) =>
                                            void subirFoto(e.target.files?.[0])
                                        }
                                    />
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={subiendo}
                                        onClick={() => camara.current?.click()}
                                    >
                                        {subiendo && <Spinner />}
                                        {ficha.tiene_foto
                                            ? 'Cambiar foto'
                                            : 'Tomar o subir foto'}
                                    </Button>
                                    {ficha.tiene_foto && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="text-peligro"
                                            onClick={() => setQuitar(true)}
                                        >
                                            Quitar foto
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>

                    <dl
                        className={cn(
                            'grid grid-cols-2 gap-2 text-sm',
                            registra && 'sm:grid-cols-5',
                        )}
                    >
                        {[
                            ...(registra
                                ? [
                                      ['Registros', num(cifras.registros)],
                                      ['Sin mesa', num(cifras.sin_mesa)],
                                      ['Duplicados', num(cifras.duplicados)],
                                      [
                                          'Último registro',
                                          cifras.ultimo_registro
                                              ? fechaAnio2(
                                                    cifras.ultimo_registro,
                                                )
                                              : '—',
                                      ],
                                  ]
                                : []),
                            [
                                'Último ingreso',
                                ficha.ultimo_acceso
                                    ? fechaAnio2(ficha.ultimo_acceso)
                                    : 'nunca',
                            ],
                        ].map(([etiqueta, valor]) => (
                            <div
                                key={etiqueta}
                                className="rounded-control border border-borde p-2"
                            >
                                <dt className="text-suave">{etiqueta}</dt>
                                <dd className="font-semibold">{valor}</dd>
                            </div>
                        ))}
                    </dl>

                    {ficha.como_referido.length > 0 && (
                        <Alert role="status">
                            <AlertDescription>
                                {`Esta cédula también aparece como referido de: ${ficha.como_referido.map((l) => `${l.codigo} · ${l.nombre}`).join('; ')}.`}
                            </AlertDescription>
                        </Alert>
                    )}

                    {lectura ? (
                        <DatosFicha ficha={ficha} />
                    ) : (
                        <form
                            id={`${id}-form`}
                            onSubmit={guardar}
                            className="grid gap-4 sm:grid-cols-2"
                        >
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
                                            form.setData(
                                                'nombre',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        minLength={5}
                                        maxLength={100}
                                    />
                                )}
                            </Campo>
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
                                id={`${id}-telefono`}
                                etiqueta="Teléfono"
                                error={form.errors.telefono}
                            >
                                {(control) => (
                                    <Input
                                        {...control}
                                        value={form.data.telefono}
                                        onChange={(e) =>
                                            form.setData(
                                                'telefono',
                                                e.target.value,
                                            )
                                        }
                                        required
                                        inputMode="tel"
                                        autoComplete="off"
                                    />
                                )}
                            </Campo>
                            <div className="grid gap-4 sm:col-span-2">
                                <SelectorLugar
                                    id={`${id}-lugar`}
                                    municipios={municipios}
                                    puestos={catalogos.puestos}
                                    valor={{
                                        municipio_id: form.data.municipio_id,
                                        puesto_id: form.data.puesto_id,
                                        puesto_texto: form.data.puesto_texto,
                                    }}
                                    // El barrio es del municipio de votación: al cambiar de municipio se borra.
                                    onCambiar={(lugar) =>
                                        form.setData((datos) => ({
                                            ...datos,
                                            ...lugar,
                                            ...(lugar.municipio_id ===
                                            datos.municipio_id
                                                ? {}
                                                : {
                                                      barrio_id: null,
                                                      barrio_texto: '',
                                                  }),
                                        }))
                                    }
                                    errores={form.errors}
                                    puestoActual={ficha.puesto_id}
                                />
                            </div>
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
                                            form.setData('mesa', e.target.value)
                                        }
                                        required
                                        maxLength={10}
                                    />
                                )}
                            </Campo>
                            <SelectorBarrio
                                id={`${id}-barrio`}
                                barrios={catalogos.barrios}
                                municipioId={form.data.municipio_id}
                                valor={{
                                    barrio_id: form.data.barrio_id,
                                    barrio_texto: form.data.barrio_texto,
                                }}
                                onCambiar={(barrio) =>
                                    form.setData((datos) => ({
                                        ...datos,
                                        ...barrio,
                                    }))
                                }
                                errores={form.errors}
                                actual={barrioActual}
                            />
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
                        </form>
                    )}

                    {ficha.ficha_actualizada && (
                        <p className="text-sm text-suave">{`Ficha actualizada el ${fechaCorta(ficha.ficha_actualizada)}.`}</p>
                    )}
                </div>
            </Modal>
            <Confirmar
                abierto={quitar}
                onCerrar={() => setQuitar(false)}
                titulo="Quitar foto"
                mensaje="¿Eliminar la foto de esta ficha?"
                textoConfirmar="Quitar foto"
                peligro
                onConfirmar={() =>
                    new Promise<boolean>((terminar) =>
                        router.delete(destroy.url(ficha.id), {
                            preserveScroll: true,
                            preserveState: true,
                            onSuccess: () => recargarFicha(ficha.id),
                            onFinish: () => terminar(true),
                        }),
                    )
                }
            />
        </>
    );
}

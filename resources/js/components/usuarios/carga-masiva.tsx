import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Campo from '@/components/campo';
import Confirmar from '@/components/confirmar';
import Modal from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { descargarCredenciales } from '@/lib/credenciales';
import { num } from '@/lib/formato';
import { importar } from '@/routes/usuarios';
import type { CredencialCreada } from '@/types/usuarios';

const EJEMPLO = [
    ';Ana Pérez;3001234567;C-001',
    'L-020;Beto Ruiz;;;lider',
    ';Carla Gómez;;;coordinador',
].join('\n');

/** Errores `lineas.{n}` del servidor, en el orden del texto. */
function erroresPorLinea(errores: Record<string, string>): string[] {
    return Object.entries(errores)
        .filter(([clave]) => /^lineas\.\d+$/.test(clave))
        .sort(([a], [b]) => Number(a.slice(7)) - Number(b.slice(7)))
        .map(([, mensaje]) => mensaje);
}

type Props = { onCerrar: () => void };

/**
 * Carga masiva (RF-USU-04): texto pegado, errores por línea (todo o nada) y, al crear, las
 * credenciales con su descarga. Las contraseñas no se vuelven a mostrar: cerrar sin
 * descargarlas pide confirmación.
 */
export default function CargaMasiva({ onCerrar }: Props) {
    const form = useForm({ lineas: '' });
    const [creados, setCreados] = useState<CredencialCreada[] | null>(null);
    const [descargado, setDescargado] = useState(false);
    const [confirmar, setConfirmar] = useState(false);
    const errores = form.errors as Record<string, string>;
    const porLinea = erroresPorLinea(errores);

    function enviar(e: FormEvent) {
        e.preventDefault();
        form.post(importar.url(), {
            preserveScroll: true,
            onFlash: (flash) => {
                if (flash.creados) {
                    setCreados(flash.creados);
                    form.reset();
                }
            },
        });
    }

    if (creados) {
        const cerrar = () => (descargado ? onCerrar() : setConfirmar(true));

        return (
            <>
                <Modal
                    abierto
                    onCerrar={cerrar}
                    titulo={`${num(creados.length)} usuario(s) creados`}
                    descripcion="Descargue las credenciales ahora: las contraseñas temporales no se volverán a mostrar. Entréguelas de forma privada."
                    acciones={
                        <>
                            <Button variant="outline" onClick={cerrar}>
                                Listo
                            </Button>
                            <Button
                                onClick={() => {
                                    descargarCredenciales(creados);
                                    setDescargado(true);
                                }}
                            >
                                ⬇ Descargar credenciales (Excel/CSV)
                            </Button>
                        </>
                    }
                >
                    <div
                        className="overflow-x-auto"
                        role="region"
                        aria-label="Usuarios creados"
                        tabIndex={0}
                    >
                        <table className="w-full text-left text-sm">
                            <thead className="text-suave">
                                <tr>
                                    <th className="py-1 pr-3">Código</th>
                                    <th className="py-1 pr-3">Nombre</th>
                                    <th className="py-1 pr-3">Rol</th>
                                    <th className="py-1">Contraseña</th>
                                </tr>
                            </thead>
                            <tbody>
                                {creados.map((c) => (
                                    <tr
                                        key={c.codigo}
                                        className="border-t border-borde"
                                    >
                                        <td className="py-1.5 pr-3 font-mono">
                                            {c.codigo}
                                        </td>
                                        <td className="py-1.5 pr-3">
                                            {c.nombre}
                                        </td>
                                        <td className="py-1.5 pr-3">{c.rol}</td>
                                        <td className="py-1.5 font-mono select-all">
                                            {c.clave}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Modal>
                <Confirmar
                    abierto={confirmar}
                    onCerrar={() => setConfirmar(false)}
                    titulo="¿Cerrar sin descargar las credenciales?"
                    mensaje="Las contraseñas temporales no se volverán a mostrar."
                    textoConfirmar="Cerrar sin descargar"
                    peligro
                    onConfirmar={onCerrar}
                />
            </>
        );
    }

    return (
        <Modal
            abierto
            onCerrar={onCerrar}
            titulo="Carga masiva de usuarios"
            descripcion="Una persona por línea: código; nombre; teléfono; código del coordinador; rol (lider o coordinador). El código vacío se asigna solo y el rol vacío es líder. También puede pegar filas copiadas de Excel."
            acciones={
                <>
                    <Button variant="outline" onClick={onCerrar}>
                        Cancelar
                    </Button>
                    <Button
                        type="submit"
                        form="carga-masiva"
                        disabled={form.processing}
                    >
                        {form.processing && <Spinner />}
                        Crear usuarios
                    </Button>
                </>
            }
        >
            <form id="carga-masiva" onSubmit={enviar} className="grid gap-3">
                <Campo
                    id="carga-lineas"
                    etiqueta="Usuarios (uno por línea)"
                    error={errores.lineas}
                >
                    {(control) => (
                        <Textarea
                            {...control}
                            value={form.data.lineas}
                            onChange={(e) =>
                                form.setData('lineas', e.target.value)
                            }
                            placeholder={EJEMPLO}
                            rows={8}
                            spellCheck={false}
                            className="font-mono text-sm"
                            autoFocus
                        />
                    )}
                </Campo>
                {porLinea.length > 0 && (
                    <ul className="grid max-h-60 gap-1 overflow-y-auto rounded-control bg-peligro-fondo p-3 text-sm text-peligro">
                        {porLinea.map((mensaje) => (
                            <li key={mensaje}>{mensaje}</li>
                        ))}
                    </ul>
                )}
            </form>
        </Modal>
    );
}

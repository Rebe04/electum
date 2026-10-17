import { useCallback, useEffect, useRef, useState } from 'react';
import { debeVerificar, normalizarCedula } from '@/lib/cedula';
import { verificar as rutaVerificar } from '@/routes/referidos';
import type { EstadoCedula } from '@/types/referidos';

type Verificada = { cedula: string; estado: EstadoCedula };

/**
 * Verificación de la cédula en vivo (RF-REF-04): al salir del campo con 3 dígitos o más. La
 * última cédula verificada no se vuelve a pedir: se muestra su resultado. Si la consulta falla
 * (límite por minuto, sesión vencida, sin conexión) no se muestra nada: el servidor revisa de
 * nuevo al guardar. Al editar, `excluir` es el registro que se edita.
 */
export function useVerificarCedula(excluir?: number) {
    const [estado, setEstado] = useState<EstadoCedula | null>(null);
    const ultima = useRef<Verificada | null>(null);
    const pendiente = useRef<AbortController | null>(null);

    useEffect(() => () => pendiente.current?.abort(), []);

    /** Al escribir: se borra el aviso y se cancela la consulta en curso. */
    const limpiar = useCallback(() => {
        pendiente.current?.abort();
        pendiente.current = null;
        setEstado(null);
    }, []);

    /** Tras guardar: también se olvida la última verificada (ya cambió su estado). */
    const reiniciar = useCallback(() => {
        limpiar();
        ultima.current = null;
    }, [limpiar]);

    const verificar = useCallback(
        async (valor: string) => {
            const cedula = normalizarCedula(valor);

            if (ultima.current?.cedula === cedula) {
                setEstado(ultima.current.estado);

                return;
            }

            if (!debeVerificar(valor, ultima.current?.cedula ?? null)) {
                return;
            }

            pendiente.current?.abort();
            const control = new AbortController();
            pendiente.current = control;

            try {
                const respuesta = await fetch(
                    rutaVerificar.url({
                        query: excluir ? { cedula, excluir } : { cedula },
                    }),
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: control.signal,
                    },
                );

                if (!respuesta.ok) {
                    return;
                }

                const datos = (await respuesta.json()) as {
                    estado: EstadoCedula;
                };
                ultima.current = { cedula, estado: datos.estado };
                setEstado(datos.estado);
            } catch {
                // Cancelada al escribir o sin conexión: sin aviso.
            } finally {
                if (pendiente.current === control) {
                    pendiente.current = null;
                }
            }
        },
        [excluir],
    );

    return { estado, verificar, limpiar, reiniciar };
}

import { useCallback, useEffect, useRef, useState } from 'react';
import { normalizarCedula } from '@/lib/cedula';
import { verificarTelefono as rutaVerificar } from '@/routes/referidos';

/** Teléfono como lo guarda el servidor (RN-07): solo dígitos y sin el 57 de un número de 12. */
export function normalizarTelefono(valor: string): string {
    const digitos = valor.replace(/\D/g, '');

    return digitos.length === 12 && digitos.startsWith('57')
        ? digitos.slice(2)
        : digitos;
}

/**
 * Teléfono repetido en vivo (RF-REF-12): al salir del campo con 7 dígitos o más se pregunta si
 * otra persona (otra cédula) ya tiene ese número. Solo es un aviso: si la consulta falla no se
 * muestra nada. Al editar, `excluir` es el registro que se edita.
 */
export function useVerificarTelefono(excluir?: number) {
    const [repetido, setRepetido] = useState(false);
    const pendiente = useRef<AbortController | null>(null);

    useEffect(() => () => pendiente.current?.abort(), []);

    /** Al escribir: se borra el aviso y se cancela la consulta en curso. */
    const limpiar = useCallback(() => {
        pendiente.current?.abort();
        pendiente.current = null;
        setRepetido(false);
    }, []);

    const verificar = useCallback(
        async (valor: string, cedulaEscrita: string) => {
            const telefono = normalizarTelefono(valor);

            if (telefono.length < 7 || telefono.length > 10) {
                return;
            }

            pendiente.current?.abort();
            const control = new AbortController();
            pendiente.current = control;
            const cedula = normalizarCedula(cedulaEscrita);

            try {
                const respuesta = await fetch(
                    rutaVerificar.url({
                        query: {
                            telefono,
                            ...(cedula.length >= 3 && { cedula }),
                            ...(excluir && { excluir }),
                        },
                    }),
                    {
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        signal: control.signal,
                    },
                );

                if (respuesta.ok) {
                    const datos = (await respuesta.json()) as {
                        repetido: boolean;
                    };
                    setRepetido(datos.repetido);
                }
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

    return { repetido, verificar, limpiar };
}

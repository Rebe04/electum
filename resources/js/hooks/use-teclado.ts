import { useEffect, useState } from 'react';

export type Teclado = {
    /** Espacio (px) entre el borde inferior de la vista visible y el de la ventana: lo que tapa el teclado. */
    alto: number;
    /** Alto (px) de la vista visible. */
    visible: number;
};

const sinTeclado: Teclado = { alto: 0, visible: 0 };

/** Menos que esto son barras del navegador que aparecen o se esconden, no un teclado. */
const altoMinimo = 80;

function medir(): Teclado {
    const vista = window.visualViewport;

    // Con zoom de dedos la vista visible también se achica, pero no hay teclado.
    if (!vista || vista.scale > 1.01) {
        return sinTeclado;
    }

    // offsetTop cuenta: al enfocar un campo el navegador también desplaza la vista hacia arriba.
    const alto = Math.max(
        0,
        Math.round(window.innerHeight - vista.height - vista.offsetTop),
    );

    return alto >= altoMinimo
        ? { alto, visible: Math.round(vista.height) }
        : sinTeclado;
}

/**
 * Teclado del celular abierto sobre la página (visualViewport). Con `activo` en false no escucha
 * y devuelve alto 0. Sirve para que la hoja inferior del modal quede justo encima del teclado.
 */
export function useTeclado(activo: boolean): Teclado {
    const [teclado, setTeclado] = useState<Teclado>(sinTeclado);

    useEffect(() => {
        const vista = window.visualViewport;

        if (!activo || !vista) {
            return;
        }

        const actualizar = () =>
            setTeclado((antes) => {
                const ahora = medir();

                return ahora.alto === antes.alto &&
                    ahora.visible === antes.visible
                    ? antes
                    : ahora;
            });

        actualizar();
        vista.addEventListener('resize', actualizar);
        vista.addEventListener('scroll', actualizar);

        return () => {
            vista.removeEventListener('resize', actualizar);
            vista.removeEventListener('scroll', actualizar);
            setTeclado(sinTeclado);
        };
    }, [activo]);

    return activo ? teclado : sinTeclado;
}

// Utilidades de las pantallas de Consultas (RF-CON-02…04).
import type { MisBarrios, PestanaConsulta } from '@/types/consultas';

/** Pestañas de una consulta, en su orden (RF-CON-02). */
export const PESTANAS: { id: PestanaConsulta; titulo: string }[] = [
    { id: 'campo', titulo: 'Trabajo de campo' },
    { id: 'resultados', titulo: 'Resultados' },
    { id: 'mapa', titulo: 'Mapa' },
    { id: 'metas', titulo: 'Barrios y metas' },
    { id: 'configuracion', titulo: 'Configuración' },
];

const CLAVE_PESTANA = 'consultas.pestana';

/** El avance de una consulta sin terminar, guardado en el celular a cada toque (RF-CON-11). */
export type BorradorConsulta = {
    consulta_id: number;
    barrio_id: number;
    /** Nombre del barrio, para el aviso. */
    barrio: string;
    paso: number | 'revision';
    respuestas: Record<string, string>;
};

/** Una consulta lleva "mucho tiempo" sin enviarse a las 24 horas (RF-CON-11). */
export const SIN_ENVIAR_MS = 24 * 60 * 60 * 1000;

/**
 * Lo descargado con la versión anterior traía `campo`, `titulo` y las opciones como texto: lo que
 * se responda con eso se envía con esas claves y el servidor lo reconoce (RF-CON-12).
 */
export function normalizarMisBarrios(datos: MisBarrios): MisBarrios {
    return {
        consultas: datos.consultas.map((c) => ({
            ...c,
            preguntas: c.preguntas.map((p) => {
                const anterior = p as unknown as {
                    campo?: string;
                    titulo?: string;
                    opciones: (
                        | string
                        | { id: number | string; texto: string }
                    )[];
                };

                return anterior.campo === undefined
                    ? p
                    : {
                          id: anterior.campo,
                          texto: anterior.titulo ?? '',
                          opciones: anterior.opciones.map((o) =>
                              typeof o === 'string' ? { id: o, texto: o } : o,
                          ),
                      };
            }),
        })),
    };
}

/** Una opción por línea: sin espacios de más y sin líneas vacías (RN-08). */
export function lineas(texto: string): string[] {
    return texto
        .split(/\r?\n/)
        .map((linea) => linea.trim().replace(/\s+/g, ' '))
        .filter((linea) => linea !== '');
}

/**
 * Primer error de una lista: el de la lista entera (`preguntas.0.opciones`) o el de una de sus
 * opciones (`preguntas.0.opciones.3`).
 */
export function errorDeLista(
    errores: Partial<Record<string, string>>,
    lista: string,
): string | undefined {
    const clave = Object.keys(errores).find(
        (c) => c === lista || c.startsWith(`${lista}.`),
    );

    return clave === undefined ? undefined : errores[clave];
}

/**
 * La última pestaña usada, para abrir otra consulta en la misma (comodidad de este navegador:
 * si no se puede leer, la primera).
 */
export function pestanaRecordada(): PestanaConsulta {
    try {
        const guardada = window.localStorage.getItem(CLAVE_PESTANA);

        return PESTANAS.find((p) => p.id === guardada)?.id ?? 'campo';
    } catch {
        return 'campo';
    }
}

export function recordarPestana(pestana: PestanaConsulta): void {
    try {
        window.localStorage.setItem(CLAVE_PESTANA, pestana);
    } catch {
        // Sin almacenamiento (modo privado): no se recuerda.
    }
}

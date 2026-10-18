// Utilidades de las pantallas de Consultas (RF-CON-02…04).
import type { PestanaConsulta } from '@/types/consultas';

/** Pestañas de una consulta, en su orden (RF-CON-02). */
export const PESTANAS: { id: PestanaConsulta; titulo: string }[] = [
    { id: 'campo', titulo: 'Trabajo de campo' },
    { id: 'resultados', titulo: 'Resultados' },
    { id: 'mapa', titulo: 'Mapa' },
    { id: 'metas', titulo: 'Barrios y metas' },
    { id: 'configuracion', titulo: 'Configuración' },
];

const CLAVE_PESTANA = 'consultas.pestana';

/** Una opción por línea: sin espacios de más y sin líneas vacías (RN-08). */
export function lineas(texto: string): string[] {
    return texto
        .split(/\r?\n/)
        .map((linea) => linea.trim().replace(/\s+/g, ' '))
        .filter((linea) => linea !== '');
}

/**
 * Primer error de una lista: el de la lista entera (`candidatos`) o el de una de sus
 * opciones (`candidatos.3`).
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

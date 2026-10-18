// Cola sin señal (RF-DIA-05; también RF-CON-12): lo que no se pudo enviar se guarda en el celular
// (IndexedDB `referenciados`; si no está disponible, en memoria) y se envía después, en orden,
// de a uno, solo lo del usuario actual. Guarda también la última información descargada.
import { openDB } from 'idb';
import type { DBSchema, IDBPDatabase } from 'idb';
import type { CamposE14 } from '@/lib/e14';

/** Foto guardada como bytes: algunos Safari de iPhone no guardan bien un Blob en IndexedDB. */
export type FotoGuardada = { datos: ArrayBuffer; tipo: string };

export type PendienteE14 = {
    cliente_id: string;
    usuario: number;
    mesa: number;
    campos: CamposE14;
    foto: FotoGuardada | null;
    /** ISO 8601: orden de envío. */
    guardado_en: string;
};

type UltimaInfo = { clave: string; datos: unknown; guardado_en: string };

interface Esquema extends DBSchema {
    pendientes: { key: string; value: PendienteE14 };
    ultima_info: { key: string; value: UltimaInfo };
}

const BASE = 'referenciados';
const VERSION = 1;

let conexion: Promise<IDBPDatabase<Esquema> | null> | null = null;
const memoria = {
    pendientes: new Map<string, PendienteE14>(),
    ultima_info: new Map<string, UltimaInfo>(),
};

/** La base, o null si este navegador no la permite (modo privado, sin IndexedDB): queda en memoria. */
function base(): Promise<IDBPDatabase<Esquema> | null> {
    conexion ??= (async () => {
        if (typeof indexedDB === 'undefined') {
            return null;
        }

        try {
            return await openDB<Esquema>(BASE, VERSION, {
                upgrade(db) {
                    db.createObjectStore('pendientes', {
                        keyPath: 'cliente_id',
                    });
                    db.createObjectStore('ultima_info', { keyPath: 'clave' });
                },
            });
        } catch {
            return null;
        }
    })();

    return conexion;
}

/** Solo para pruebas: cierra la conexión y olvida la memoria (como cerrar y abrir la app). */
export async function reiniciarCola(): Promise<void> {
    const db = await conexion;
    db?.close();
    conexion = null;
    memoria.pendientes.clear();
    memoria.ultima_info.clear();
}

export async function guardarPendiente(item: PendienteE14): Promise<void> {
    const db = await base();

    try {
        if (db) {
            await db.put('pendientes', item);

            return;
        }
    } catch {
        // Sin espacio o base dañada: al menos queda en memoria mientras la app siga abierta.
    }

    memoria.pendientes.set(item.cliente_id, item);
}

export async function quitarPendiente(clienteId: string): Promise<void> {
    memoria.pendientes.delete(clienteId);
    const db = await base();

    try {
        await db?.delete('pendientes', clienteId);
    } catch {
        // Si no se pudo borrar, un reintento posterior responde "repetido" sin duplicar.
    }
}

/** Pendientes del usuario, del más antiguo al más reciente. */
export async function pendientesDe(usuario: number): Promise<PendienteE14[]> {
    const db = await base();
    let guardados: PendienteE14[] = [];

    try {
        guardados = db ? await db.getAll('pendientes') : [];
    } catch {
        guardados = [];
    }

    const todos = new Map(guardados.map((p) => [p.cliente_id, p]));

    for (const [clave, item] of memoria.pendientes) {
        todos.set(clave, item);
    }

    return [...todos.values()]
        .filter((p) => p.usuario === usuario)
        .sort((a, b) => a.guardado_en.localeCompare(b.guardado_en));
}

export async function guardarUltimaInfo(
    tipo: string,
    usuario: number,
    datos: unknown,
): Promise<void> {
    const item = {
        clave: `${tipo}:${usuario}`,
        datos,
        guardado_en: new Date().toISOString(),
    };
    memoria.ultima_info.set(item.clave, item);
    const db = await base();

    try {
        await db?.put('ultima_info', item);
    } catch {
        // Queda en memoria.
    }
}

export async function ultimaInfo<T>(
    tipo: string,
    usuario: number,
): Promise<T | null> {
    const clave = `${tipo}:${usuario}`;
    const db = await base();
    let item: UltimaInfo | undefined;

    try {
        item = db ? await db.get('ultima_info', clave) : undefined;
    } catch {
        item = undefined;
    }

    item ??= memoria.ultima_info.get(clave);

    return item ? (item.datos as T) : null;
}

/** Qué hacer con un pendiente después de intentar enviarlo. */
export type Decision =
    | { tipo: 'enviado' }
    /** No se pudo ahora (sin red, sesión terminada, límite, servidor): se para y se conserva todo. */
    | { tipo: 'detener' }
    /** El servidor lo rechazó: se quita y se avisa. */
    | { tipo: 'descartar'; mensaje: string };

export type ResultadoSincronizacion = {
    enviados: number;
    descartados: { item: PendienteE14; mensaje: string }[];
    detenido: boolean;
};

let enCurso: Promise<ResultadoSincronizacion> | null = null;

/**
 * Envía los pendientes del usuario en orden, de a uno. Si ya hay una sincronización en curso,
 * devuelve esa misma (nunca dos a la vez).
 */
export function sincronizar(
    usuario: number,
    enviar: (item: PendienteE14) => Promise<Decision>,
): Promise<ResultadoSincronizacion> {
    enCurso ??= (async () => {
        const resultado: ResultadoSincronizacion = {
            enviados: 0,
            descartados: [],
            detenido: false,
        };

        try {
            for (const item of await pendientesDe(usuario)) {
                const decision = await enviar(item);

                if (decision.tipo === 'detener') {
                    resultado.detenido = true;
                    break;
                }

                await quitarPendiente(item.cliente_id);

                if (decision.tipo === 'enviado') {
                    resultado.enviados++;
                } else {
                    resultado.descartados.push({
                        item,
                        mensaje: decision.mensaje,
                    });
                }
            }
        } finally {
            enCurso = null;
        }

        return resultado;
    })();

    return enCurso;
}

/** Espera a que termine la sincronización en curso, si la hay (sin empezar una nueva). */
export async function esperarSincronizacion(): Promise<void> {
    await enCurso;
}

export async function fotoGuardada(
    foto: Blob | null,
): Promise<FotoGuardada | null> {
    return foto
        ? { datos: await foto.arrayBuffer(), tipo: foto.type || 'image/jpeg' }
        : null;
}

export function fotoDe(guardada: FotoGuardada | null): Blob | null {
    return guardada
        ? new Blob([guardada.datos], { type: guardada.tipo })
        : null;
}

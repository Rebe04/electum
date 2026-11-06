// Cola sin señal (RF-DIA-05 y RF-CON-12): lo que no se pudo enviar se guarda en el celular
// (IndexedDB `referenciados`; si no está disponible, en memoria) y se envía después, en orden,
// de a uno, solo lo del usuario actual. Un almacén por tipo: `pendientes` (E-14) y `consultas`.
// Guarda también la última información descargada.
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

/** Respuesta de una consulta que espera señal (RF-CON-12): anónima, sin datos de quien responde. */
export type PendienteConsulta = {
    cliente_id: string;
    usuario: number;
    consulta_id: number;
    barrio_id: number;
    /** Nombre del barrio, para los avisos. */
    barrio: string;
    respuestas: Record<string, string>;
    /** ISO 8601: hora del celular al guardar (`capturada_en`). */
    capturada_en: string;
    /** ISO 8601: orden de envío. */
    guardado_en: string;
};

type UltimaInfo = { clave: string; datos: unknown; guardado_en: string };

/** Lo que guarda cada almacén de la cola. */
type Pendientes = {
    pendientes: PendienteE14;
    consultas: PendienteConsulta;
};

export type Almacen = keyof Pendientes;

interface Esquema extends DBSchema {
    pendientes: { key: string; value: PendienteE14 };
    consultas: { key: string; value: PendienteConsulta };
    ultima_info: { key: string; value: UltimaInfo };
}

const BASE = 'referenciados';
/** 1: E-14 y última información. 2: respuestas de consultas (F19). */
const VERSION = 2;

/** Clave de la escritura de prueba de `almacenamientoDisponible`. */
const PRUEBA = '__prueba';

let conexion: Promise<IDBPDatabase<Esquema> | null> | null = null;
const memoria: {
    [A in Almacen]: Map<string, Pendientes[A]>;
} & { ultima_info: Map<string, UltimaInfo> } = {
    pendientes: new Map(),
    consultas: new Map(),
    ultima_info: new Map(),
};

/**
 * Espera máxima para abrir la base. Si otra pestaña vieja de la app la tiene abierta con la versión
 * anterior, la actualización queda bloqueada: mejor seguir en memoria que dejar el guardado colgado.
 */
export const ESPERA_BASE_MS = 3_000;

/** La base, o null si este navegador no la permite (modo privado, sin IndexedDB): queda en memoria. */
function base(): Promise<IDBPDatabase<Esquema> | null> {
    conexion ??= (async () => {
        if (typeof indexedDB === 'undefined') {
            return null;
        }

        try {
            const apertura = openDB<Esquema>(BASE, VERSION, {
                upgrade(db, anterior) {
                    if (anterior < 1) {
                        db.createObjectStore('pendientes', {
                            keyPath: 'cliente_id',
                        });
                        db.createObjectStore('ultima_info', {
                            keyPath: 'clave',
                        });
                    }

                    if (anterior < 2) {
                        db.createObjectStore('consultas', {
                            keyPath: 'cliente_id',
                        });
                    }
                },
                // Una versión nueva abierta en otra pestaña: esta cede la base y la vuelve a abrir
                // la próxima vez (con la versión nueva).
                blocking() {
                    void apertura.then((db) => db.close());
                    conexion = null;
                },
            });
            let reloj: ReturnType<typeof setTimeout> | undefined;
            const limite = new Promise<null>((listo) => {
                reloj = setTimeout(() => listo(null), ESPERA_BASE_MS);
            });
            const db = await Promise.race([apertura, limite]);
            clearTimeout(reloj);

            if (db === null) {
                // Bloqueada: si se abre después, se cierra; lo de ahora queda en memoria.
                void apertura
                    .then((tarde) => tarde.close())
                    .catch(() => undefined);
                conexion = null;
            }

            return db;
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
    memoria.consultas.clear();
    memoria.ultima_info.clear();
}

/** Guarda un reporte E-14. Devuelve false si solo quedó en memoria (se pierde al cerrar la app). */
export async function guardarPendiente(item: PendienteE14): Promise<boolean> {
    return guardarEn('pendientes', item);
}

export async function quitarPendiente(clienteId: string): Promise<void> {
    await quitarDe('pendientes', clienteId);
}

/** Pendientes E-14 del usuario, del más antiguo al más reciente. */
export async function pendientesDe(usuario: number): Promise<PendienteE14[]> {
    return leerDe('pendientes', usuario);
}

/** Guarda una respuesta. Devuelve false si solo quedó en memoria (se pierde al cerrar la app). */
export async function guardarConsultaPendiente(
    item: PendienteConsulta,
): Promise<boolean> {
    return guardarEn('consultas', item);
}

export async function quitarConsultaPendiente(
    clienteId: string,
): Promise<void> {
    await quitarDe('consultas', clienteId);
}

/** Respuestas de consultas del usuario que esperan señal, de la más antigua a la más reciente. */
export async function consultasPendientesDe(
    usuario: number,
): Promise<PendienteConsulta[]> {
    return leerDe('consultas', usuario);
}

async function guardarEn<A extends Almacen>(
    almacen: A,
    item: Pendientes[A],
): Promise<boolean> {
    const db = await base();

    try {
        if (db) {
            // Cada almacén guarda su propio tipo; idb no relaciona el nombre genérico con su valor.
            await db.put(almacen, item as never);

            return true;
        }
    } catch {
        // Sin espacio o base dañada: al menos queda en memoria mientras la app siga abierta.
    }

    enMemoria(almacen).set(item.cliente_id, item);

    return false;
}

/**
 * ¿Este celular puede guardar de verdad (RF-CON-12)? Hace una escritura de prueba: en modo privado o
 * sin espacio lo guardado solo viviría en memoria y se perdería al cerrar la app.
 */
export async function almacenamientoDisponible(): Promise<boolean> {
    const db = await base();

    if (!db) {
        return false;
    }

    try {
        await db.put('ultima_info', {
            clave: PRUEBA,
            datos: null,
            guardado_en: new Date().toISOString(),
        });
        await db.delete('ultima_info', PRUEBA);

        return true;
    } catch {
        return false;
    }
}

/** La copia en memoria de un almacén, con su tipo (TypeScript no lo deduce del nombre genérico). */
function enMemoria<A extends Almacen>(almacen: A): Map<string, Pendientes[A]> {
    return memoria[almacen] as Map<string, Pendientes[A]>;
}

async function quitarDe(almacen: Almacen, clienteId: string): Promise<void> {
    memoria[almacen].delete(clienteId);
    const db = await base();

    try {
        await db?.delete(almacen, clienteId);
    } catch {
        // Si no se pudo borrar, un reintento posterior responde "repetido" sin duplicar.
    }
}

async function leerDe<A extends Almacen>(
    almacen: A,
    usuario: number,
): Promise<Pendientes[A][]> {
    const db = await base();
    let guardados: Pendientes[A][] = [];

    try {
        guardados = db ? ((await db.getAll(almacen)) as Pendientes[A][]) : [];
    } catch {
        guardados = [];
    }

    const todos = new Map(guardados.map((p) => [p.cliente_id, p]));

    for (const [clave, item] of enMemoria(almacen)) {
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

export async function borrarUltimaInfo(
    tipo: string,
    usuario: number,
): Promise<void> {
    const clave = `${tipo}:${usuario}`;
    memoria.ultima_info.delete(clave);
    const db = await base();

    try {
        await db?.delete('ultima_info', clave);
    } catch {
        // Si no se pudo borrar, queda hasta la próxima vez.
    }
}

/** Qué hacer con un pendiente después de intentar enviarlo. */
export type Decision =
    | { tipo: 'enviado' }
    /** No se pudo ahora (sin red, sesión terminada, límite, servidor): se para y se conserva todo. */
    | { tipo: 'detener'; motivo?: MotivoDetencion }
    /** El servidor lo rechazó: se quita y se avisa. */
    | { tipo: 'descartar'; mensaje: string }
    /** El servidor lo guardó, pero no lo contó (RF-CON-13): se quita y se avisa. */
    | { tipo: 'por_revisar'; mensaje: string }
    /** El servidor no lo aceptó y no se sabe por qué: sigue en el celular, se pasa al siguiente. */
    | { tipo: 'conservar'; mensaje: string };

export type MotivoDetencion = 'sesion' | 'sin_red' | 'limite' | 'servidor';

export type ResultadoSincronizacion<T = PendienteE14> = {
    enviados: number;
    descartados: { item: T; mensaje: string }[];
    porRevisar: { item: T; mensaje: string }[];
    /** Siguen en el celular porque el servidor no los aceptó (RF-CON-12). */
    conservados: number;
    detenido: boolean;
    motivo?: MotivoDetencion;
    /** Se detuvo porque la sesión terminó: hay que ingresar de nuevo para enviar lo guardado. */
    sesionTerminada?: boolean;
};

/** Lo que una pantalla está enviando: la cola no lo envía dos veces al mismo tiempo. */
const enEnvioDirecto = new Set<string>();

/** Mientras dura `envio`, la cola deja quieto ese pendiente (ya está guardado por si algo falla). */
export async function conEnvioDirecto<T>(
    clienteId: string,
    envio: () => Promise<T>,
): Promise<T> {
    enEnvioDirecto.add(clienteId);

    try {
        return await envio();
    } finally {
        enEnvioDirecto.delete(clienteId);
    }
}

/** Sincronización en curso de cada almacén (nunca dos a la vez del mismo). */
const enCurso: {
    [A in Almacen]?: Promise<ResultadoSincronizacion<Pendientes[A]>>;
} = {};

/**
 * Envía los pendientes E-14 del usuario en orden, de a uno. Si ya hay una sincronización en
 * curso, devuelve esa misma.
 */
export function sincronizar(
    usuario: number,
    enviar: (item: PendienteE14) => Promise<Decision>,
): Promise<ResultadoSincronizacion> {
    return sincronizarAlmacen('pendientes', usuario, enviar);
}

/** Lo mismo con las respuestas de consultas (RF-CON-12). */
export function sincronizarConsultas(
    usuario: number,
    enviar: (item: PendienteConsulta) => Promise<Decision>,
): Promise<ResultadoSincronizacion<PendienteConsulta>> {
    return sincronizarAlmacen('consultas', usuario, enviar);
}

function sincronizarAlmacen<A extends Almacen>(
    almacen: A,
    usuario: number,
    enviar: (item: Pendientes[A]) => Promise<Decision>,
): Promise<ResultadoSincronizacion<Pendientes[A]>> {
    const actual = enCurso[almacen] as
        | Promise<ResultadoSincronizacion<Pendientes[A]>>
        | undefined;

    if (actual) {
        return actual;
    }

    const nueva = (async () => {
        const resultado: ResultadoSincronizacion<Pendientes[A]> = {
            enviados: 0,
            descartados: [],
            porRevisar: [],
            conservados: 0,
            detenido: false,
        };

        try {
            for (const item of await leerDe(almacen, usuario)) {
                // Lo está enviando la pantalla en este momento (RF-DIA-05).
                if (enEnvioDirecto.has(item.cliente_id)) {
                    continue;
                }

                const decision = await enviar(item);

                if (decision.tipo === 'detener') {
                    resultado.detenido = true;
                    resultado.motivo = decision.motivo;
                    resultado.sesionTerminada = decision.motivo === 'sesion';
                    break;
                }

                if (decision.tipo === 'conservar') {
                    resultado.conservados++;
                    continue;
                }

                await quitarDe(almacen, item.cliente_id);

                if (decision.tipo === 'enviado') {
                    resultado.enviados++;
                } else if (decision.tipo === 'por_revisar') {
                    resultado.porRevisar.push({
                        item,
                        mensaje: decision.mensaje,
                    });
                } else {
                    resultado.descartados.push({
                        item,
                        mensaje: decision.mensaje,
                    });
                }
            }
        } finally {
            delete enCurso[almacen];
        }

        return resultado;
    })();
    (enCurso as Record<Almacen, unknown>)[almacen] = nueva;

    return nueva;
}

/** Espera a que termine la sincronización en curso de un almacén, si la hay (sin empezar una nueva). */
export async function esperarSincronizacion(
    almacen: Almacen = 'pendientes',
): Promise<void> {
    await enCurso[almacen];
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

import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import { openDB } from 'idb';
import {
    almacenamientoDisponible,
    conEnvioDirecto,
    consultasPendientesDe,
    esperarSincronizacion,
    guardarConsultaPendiente,
    fotoDe,
    fotoGuardada,
    guardarPendiente,
    guardarUltimaInfo,
    pendientesDe,
    quitarPendiente,
    ESPERA_BASE_MS,
    reiniciarCola,
    sincronizar,
    sincronizarConsultas,
    ultimaInfo,
} from '@/lib/cola-offline';
import type {
    Decision,
    PendienteConsulta,
    PendienteE14,
} from '@/lib/cola-offline';
import { camposVacios } from '@/lib/e14';

function pendiente(
    cliente: string,
    cambios: Partial<PendienteE14> = {},
): PendienteE14 {
    return {
        cliente_id: cliente,
        usuario: 7,
        mesa: 1,
        campos: camposVacios(),
        foto: null,
        guardado_en: '2026-10-25T13:00:00.000Z',
        ...cambios,
    };
}

beforeEach(async () => {
    // Base nueva para cada prueba.
    await reiniciarCola();
    await new Promise((listo) => {
        indexedDB.deleteDatabase('referenciados').onsuccess = listo;
    });
});

describe('cola sin señal (RF-DIA-05)', () => {
    it('guarda en IndexedDB y devuelve solo los del usuario, del más antiguo al más reciente', async () => {
        await guardarPendiente(
            pendiente('b', { guardado_en: '2026-10-25T13:05:00.000Z' }),
        );
        await guardarPendiente(
            pendiente('a', { guardado_en: '2026-10-25T13:01:00.000Z' }),
        );
        await guardarPendiente(pendiente('otro', { usuario: 8 }));

        await reiniciarCola(); // como si se cerrara y abriera la app
        expect((await pendientesDe(7)).map((p) => p.cliente_id)).toEqual([
            'a',
            'b',
        ]);

        await quitarPendiente('a');
        expect((await pendientesDe(7)).map((p) => p.cliente_id)).toEqual(['b']);
    });

    it('conserva la foto como bytes y la devuelve como imagen', async () => {
        const foto = await fotoGuardada(
            new Blob(['jpeg'], { type: 'image/jpeg' }),
        );
        await guardarPendiente(pendiente('a', { foto }));

        const blob = fotoDe((await pendientesDe(7))[0]?.foto ?? null);
        expect(blob?.type).toBe('image/jpeg');
        expect(await blob?.text()).toBe('jpeg');
    });

    it('envía en orden; se detiene sin perder nada; descarta lo rechazado', async () => {
        for (const [i, cliente] of ['a', 'b', 'c', 'd'].entries()) {
            await guardarPendiente(
                pendiente(cliente, {
                    guardado_en: `2026-10-25T13:0${i}:00.000Z`,
                }),
            );
        }

        const decisiones: Record<string, Decision> = {
            a: { tipo: 'enviado' },
            b: {
                tipo: 'descartar',
                mensaje: 'La mesa 9 no está entre sus mesas.',
            },
            c: { tipo: 'detener' },
        };
        const enviar = vi.fn(
            async (item: PendienteE14) =>
                decisiones[item.cliente_id] ?? { tipo: 'enviado' as const },
        );

        const resultado = await sincronizar(7, enviar);

        expect(enviar.mock.calls.map(([p]) => p.cliente_id)).toEqual([
            'a',
            'b',
            'c',
        ]);
        expect(resultado.enviados).toBe(1);
        expect(resultado.detenido).toBe(true);
        expect(resultado.descartados.map((d) => d.mensaje)).toEqual([
            'La mesa 9 no está entre sus mesas.',
        ]);
        expect((await pendientesDe(7)).map((p) => p.cliente_id)).toEqual([
            'c',
            'd',
        ]);
    });

    it('nunca corre dos sincronizaciones a la vez', async () => {
        await guardarPendiente(pendiente('a'));
        let soltar = (): void => {};
        const enviar = vi.fn(
            () =>
                new Promise<Decision>((resolver) => {
                    soltar = () => resolver({ tipo: 'enviado' });
                }),
        );

        const primera = sincronizar(7, enviar);
        const segunda = sincronizar(7, enviar);
        await vi.waitFor(() => expect(enviar).toHaveBeenCalledTimes(1));
        let esperada = false;
        const espera = esperarSincronizacion().then(() => {
            esperada = true;
        });
        await Promise.resolve();
        expect(esperada).toBe(false);
        soltar();
        await espera;

        expect(await primera).toBe(await segunda);
        expect(enviar).toHaveBeenCalledTimes(1);
    });

    it('dice si quedó guardado de verdad o solo en memoria, y si el celular puede guardar (RF-CON-12)', async () => {
        const item = {
            cliente_id: 'x-1',
            usuario: 7,
            consulta_id: 1,
            barrio_id: 1,
            barrio: 'Centro',
            respuestas: {},
            capturada_en: '2026-10-20T10:00:00Z',
            guardado_en: '2026-10-20T10:00:00Z',
        };

        expect(await almacenamientoDisponible()).toBe(true);
        expect(await guardarConsultaPendiente(item)).toBe(true);

        vi.stubGlobal('indexedDB', undefined);
        await reiniciarCola();

        expect(await almacenamientoDisponible()).toBe(false);
        expect(await guardarConsultaPendiente(item)).toBe(false);
        vi.unstubAllGlobals();
    });

    it('conserva lo que el servidor no aceptó y sigue con los demás; por revisar sale del celular', async () => {
        const item = (cliente: string, hora: string) => ({
            cliente_id: cliente,
            usuario: 7,
            consulta_id: 1,
            barrio_id: 1,
            barrio: 'Centro',
            respuestas: {},
            capturada_en: hora,
            guardado_en: hora,
        });
        await guardarConsultaPendiente(item('uno', '2026-10-20T10:00:00Z'));
        await guardarConsultaPendiente(item('dos', '2026-10-20T10:01:00Z'));
        await guardarConsultaPendiente(item('tres', '2026-10-20T10:02:00Z'));

        const resultado = await sincronizarConsultas(7, async (p) =>
            p.cliente_id === 'uno'
                ? { tipo: 'conservar', mensaje: 'No válido.' }
                : p.cliente_id === 'dos'
                  ? { tipo: 'por_revisar', mensaje: 'Cerrada.' }
                  : { tipo: 'enviado' },
        );

        expect(resultado.conservados).toBe(1);
        expect(resultado.enviados).toBe(1);
        expect(resultado.porRevisar.map((d) => d.mensaje)).toEqual([
            'Cerrada.',
        ]);
        expect(
            (await consultasPendientesDe(7)).map((p) => p.cliente_id),
        ).toEqual(['uno']);
    });

    it('la cola no envía lo que la pantalla está enviando', async () => {
        await guardarConsultaPendiente({
            cliente_id: 'directa',
            usuario: 7,
            consulta_id: 1,
            barrio_id: 1,
            barrio: 'Centro',
            respuestas: {},
            capturada_en: '2026-10-20T10:00:00Z',
            guardado_en: '2026-10-20T10:00:00Z',
        });
        const enviar = vi.fn(async () => ({ tipo: 'enviado' }) as const);

        await conEnvioDirecto('directa', () => sincronizarConsultas(7, enviar));

        expect(enviar).not.toHaveBeenCalled();
        await sincronizarConsultas(7, enviar);
        expect(enviar).toHaveBeenCalledTimes(1);
    });

    it('sin IndexedDB queda en memoria', async () => {
        await reiniciarCola();
        vi.stubGlobal('indexedDB', undefined);

        await guardarPendiente(pendiente('a'));
        expect(await pendientesDe(7)).toHaveLength(1);

        vi.unstubAllGlobals();
    });

    it('guarda la última información descargada por usuario', async () => {
        await guardarUltimaInfo('mesas', 7, { mesas: [1, 2] });

        await reiniciarCola();
        expect(await ultimaInfo('mesas', 7)).toEqual({ mesas: [1, 2] });
        expect(await ultimaInfo('mesas', 8)).toBeNull();
    });
});

function consulta(
    cliente: string,
    cambios: Partial<PendienteConsulta> = {},
): PendienteConsulta {
    return {
        cliente_id: cliente,
        usuario: 7,
        consulta_id: 3,
        barrio_id: 10,
        barrio: 'Centro',
        respuestas: { intencion: 'Ana' },
        capturada_en: '2026-10-25T13:00:00.000Z',
        guardado_en: '2026-10-25T13:00:00.000Z',
        ...cambios,
    };
}

describe('cola sin señal de consultas (RF-CON-12)', () => {
    it('guarda las consultas aparte de los E-14, por usuario y en orden', async () => {
        await guardarConsultaPendiente(
            consulta('c2', { guardado_en: '2026-10-25T13:02:00.000Z' }),
        );
        await guardarConsultaPendiente(consulta('c1'));
        await guardarConsultaPendiente(consulta('otra', { usuario: 8 }));
        await guardarPendiente(pendiente('e14'));

        await reiniciarCola();
        expect(
            (await consultasPendientesDe(7)).map((c) => c.cliente_id),
        ).toEqual(['c1', 'c2']);
        expect((await pendientesDe(7)).map((p) => p.cliente_id)).toEqual([
            'e14',
        ]);
    });

    it('sincroniza las consultas sin tocar la cola del E-14', async () => {
        await guardarConsultaPendiente(consulta('c1'));
        await guardarConsultaPendiente(
            consulta('c2', { guardado_en: '2026-10-25T13:02:00.000Z' }),
        );
        await guardarPendiente(pendiente('e14'));
        const enviar = vi.fn(
            async (item: PendienteConsulta): Promise<Decision> =>
                item.cliente_id === 'c1'
                    ? { tipo: 'enviado' }
                    : { tipo: 'descartar', mensaje: 'Cerrada' },
        );

        const resultado = await sincronizarConsultas(7, enviar);
        await esperarSincronizacion('consultas');

        expect(resultado.enviados).toBe(1);
        expect(resultado.descartados.map((d) => d.mensaje)).toEqual([
            'Cerrada',
        ]);
        expect(await consultasPendientesDe(7)).toEqual([]);
        expect(await pendientesDe(7)).toHaveLength(1);
    });

    it('una base de la versión anterior conserva sus reportes E-14 al actualizarse', async () => {
        await reiniciarCola();
        const vieja = await openDB('referenciados', 1, {
            upgrade(db) {
                db.createObjectStore('pendientes', { keyPath: 'cliente_id' });
                db.createObjectStore('ultima_info', { keyPath: 'clave' });
            },
        });
        await vieja.put('pendientes', pendiente('viejo'));
        vieja.close();

        await guardarConsultaPendiente(consulta('nueva'));

        expect((await pendientesDe(7)).map((p) => p.cliente_id)).toEqual([
            'viejo',
        ]);
        expect(
            (await consultasPendientesDe(7)).map((c) => c.cliente_id),
        ).toEqual(['nueva']);
    });
});

describe('base bloqueada por una pestaña vieja (RF-CON-12)', () => {
    it('si la versión anterior sigue abierta en otra pestaña, guarda en memoria sin quedarse colgada', async () => {
        await reiniciarCola();
        const vieja = await openDB('referenciados', 1, {
            upgrade(db) {
                db.createObjectStore('pendientes', { keyPath: 'cliente_id' });
                db.createObjectStore('ultima_info', { keyPath: 'clave' });
            },
        });

        const inicio = Date.now();
        await guardarConsultaPendiente(consulta('en-memoria'));

        expect(Date.now() - inicio).toBeLessThan(ESPERA_BASE_MS + 1_000);
        expect(
            (await consultasPendientesDe(7)).map((c) => c.cliente_id),
        ).toEqual(['en-memoria']);
        vieja.close();
    }, 15_000);
});

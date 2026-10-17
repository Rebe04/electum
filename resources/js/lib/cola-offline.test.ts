import 'fake-indexeddb/auto';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';
import {
    esperarSincronizacion,
    fotoDe,
    fotoGuardada,
    guardarPendiente,
    guardarUltimaInfo,
    pendientesDe,
    quitarPendiente,
    reiniciarCola,
    sincronizar,
    ultimaInfo,
} from '@/lib/cola-offline';
import type { Decision, PendienteE14 } from '@/lib/cola-offline';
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

import { describe, expect, it, vi } from 'vite-plus/test';
import {
    camposVacios,
    cuadre,
    formularioDe,
    MAXIMO_BYTES,
    prepararFotoE14,
    TEXTO_FOTO_PESADA,
    validarPrevio,
    esperaParaEnvio,
} from '@/lib/e14';
import type { CamposE14 } from '@/lib/e14';

const candidatos = [
    { id: 1, nombre: 'Lista A' },
    { id: 2, nombre: 'Lista B' },
];

function campos(cambios: Partial<CamposE14> = {}): CamposE14 {
    return {
        ...camposVacios(),
        votos_urna: '90',
        votos: { 1: '50', 2: '30' },
        blanco: '5',
        nulos: '3',
        no_marcados: '2',
        ...cambios,
    };
}

describe('indicador de cuadre (RF-DIA-04)', () => {
    it('sin urna muestra solo la suma; lo vacío cuenta 0', () => {
        expect(
            cuadre(campos({ votos_urna: '', nulos: '' }), candidatos),
        ).toEqual({ estado: 'parcial', texto: 'Suma de votos: 87' });
    });

    it('avisa si la suma coincide con la urna', () => {
        expect(cuadre(campos(), candidatos)).toEqual({
            estado: 'cuadra',
            texto: '✓ La suma (90) coincide con los votos en la urna.',
        });
    });

    it('avisa si no coincide', () => {
        expect(cuadre(campos({ votos_urna: '95' }), candidatos)).toEqual({
            estado: 'descuadra',
            texto: '✕ La suma (90) no coincide con los votos en la urna (95). Revise antes de enviar.',
        });
    });
});

describe('validación previa (RF-DIA-04)', () => {
    it('primero pide la foto', () => {
        expect(validarPrevio(campos(), candidatos, false)).toEqual({
            campo: 'foto',
            mensaje: 'Tome la foto del formulario E-14.',
        });
    });

    it('pide cada número en el orden del formulario, aceptando 0', () => {
        expect(
            validarPrevio(campos({ votos: { 1: '0' } }), candidatos, true),
        ).toEqual({
            campo: 'votos.2',
            mensaje: 'Escriba los votos de Lista B (si no hubo, escriba 0).',
        });
        expect(
            validarPrevio(
                campos({ votos_urna: ' ', blanco: '' }),
                candidatos,
                true,
            ),
        ).toEqual({
            campo: 'votos_urna',
            mensaje:
                'Escriba el total de votos en la urna (si no hubo, escriba 0).',
        });
        expect(
            validarPrevio(campos({ no_marcados: '1,5' }), candidatos, true)
                ?.campo,
        ).toBe('no_marcados');
    });

    it('los sufragantes son opcionales, pero si se escriben deben ser un número', () => {
        expect(validarPrevio(campos(), candidatos, true)).toBeNull();
        expect(
            validarPrevio(campos({ sufragantes: 'cien' }), candidatos, true)
                ?.campo,
        ).toBe('sufragantes');
    });
});

describe('foto del E-14 (RF-DIA-04)', () => {
    const archivo = new File(['x'], 'e14.jpg', { type: 'image/jpeg' });

    it('reduce a 2.000 px al 80 % si queda en 1,5 MB o menos', async () => {
        const preparar = vi.fn(async () => new Blob([new Uint8Array(400_000)]));

        expect((await prepararFotoE14(archivo, preparar)).size).toBe(400_000);
        expect(preparar).toHaveBeenCalledExactlyOnceWith(archivo, 2000, 0.8);
    });

    it('si pesa más, prueba al 70 % y al 60 %', async () => {
        const pesos = [MAXIMO_BYTES + 1, MAXIMO_BYTES + 1, MAXIMO_BYTES];
        const preparar = vi.fn(
            async () => new Blob([new Uint8Array(pesos.shift() ?? 0)]),
        );

        expect((await prepararFotoE14(archivo, preparar)).size).toBe(
            MAXIMO_BYTES,
        );
        expect(
            preparar.mock.calls.map((llamada: unknown[]) => llamada[2]),
        ).toEqual([0.8, 0.7, 0.6]);
    });

    it('si aún pesa más, pide tomarla de nuevo', async () => {
        const preparar = vi.fn(
            async () => new Blob([new Uint8Array(MAXIMO_BYTES + 1)]),
        );

        await expect(prepararFotoE14(archivo, preparar)).rejects.toThrow(
            TEXTO_FOTO_PESADA,
        );
    });
});

describe('formulario multipart (doc 05 §5)', () => {
    it('envía los campos, los votos por candidato y la foto; omite lo opcional vacío', () => {
        const datos = formularioDe({
            cliente_id: 'abc-12345',
            mesa: 3,
            campos: campos({ observaciones: '  ' }),
            foto: new Blob(['jpg'], { type: 'image/jpeg' }),
        });

        expect(datos.get('cliente_id')).toBe('abc-12345');
        expect(datos.get('mesa')).toBe('3');
        expect(datos.get('votos[1]')).toBe('50');
        expect(datos.get('votos[2]')).toBe('30');
        expect(datos.has('sufragantes')).toBe(false);
        expect(datos.has('observaciones')).toBe(false);
        expect(datos.get('foto')).toBeInstanceOf(File);
    });

    it('una corrección sin foto nueva no manda la foto', () => {
        expect(
            formularioDe({
                cliente_id: 'abc-12345',
                mesa: 3,
                campos: campos(),
                foto: null,
            }).has('foto'),
        ).toBe(false);
    });
});

describe('esperaParaEnvio (RF-DIA-05)', () => {
    it('60 s más 1 s por cada 10 KB de foto', () => {
        expect(esperaParaEnvio(null)).toBe(60_000);
        expect(esperaParaEnvio(new Blob([new Uint8Array(1_536 * 1024)]))).toBe(
            60_000 + 154_000,
        );
    });
});

import { describe, expect, it } from 'vite-plus/test';
import { debeVerificar, normalizarCedula } from '@/lib/cedula';

describe('normalizarCedula (RN-06)', () => {
    it('deja solo dígitos, sin ceros a la izquierda', () => {
        expect(normalizarCedula(' 01.234.567 ')).toBe('1234567');
        expect(normalizarCedula('C.C. 98-765')).toBe('98765');
        expect(normalizarCedula('000')).toBe('');
    });
});

describe('debeVerificar (RF-REF-04)', () => {
    it('pide 3 dígitos o más', () => {
        expect(debeVerificar('12', null)).toBe(false);
        expect(debeVerificar('1.23', null)).toBe(true);
    });

    it('no repite la última verificada, aunque se escriba distinto', () => {
        expect(debeVerificar('1.234.567', '1234567')).toBe(false);
        expect(debeVerificar('1234568', '1234567')).toBe(true);
    });
});

import { beforeEach, describe, expect, it } from 'vite-plus/test';
import {
    errorDeLista,
    lineas,
    pestanaRecordada,
    recordarPestana,
} from '@/lib/consultas';

describe('lineas (RF-CON-03)', () => {
    it('da una opción por línea, sin espacios de más ni líneas vacías', () => {
        expect(lineas('  Ana   Gómez \r\n\n Beto\n   \nEn blanco')).toEqual([
            'Ana Gómez',
            'Beto',
            'En blanco',
        ]);
        expect(lineas('')).toEqual([]);
    });
});

describe('errorDeLista', () => {
    it('toma el error de la lista o el de una de sus opciones', () => {
        expect(errorDeLista({ candidatos: 'A' }, 'candidatos')).toBe('A');
        expect(errorDeLista({ 'problemas.2': 'B' }, 'problemas')).toBe('B');
        expect(errorDeLista({ candidatos_x: 'C' }, 'candidatos')).toBe(
            undefined,
        );
    });
});

describe('pestaña recordada (RF-CON-02)', () => {
    beforeEach(() => window.localStorage.clear());

    it('sin nada guardado es Trabajo de campo; luego, la última usada', () => {
        expect(pestanaRecordada()).toBe('campo');
        recordarPestana('resultados');
        expect(pestanaRecordada()).toBe('resultados');
    });

    it('ignora un valor guardado que no es una pestaña', () => {
        window.localStorage.setItem('consultas.pestana', 'otra');
        expect(pestanaRecordada()).toBe('campo');
    });
});

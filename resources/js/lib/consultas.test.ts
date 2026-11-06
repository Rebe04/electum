import { beforeEach, describe, expect, it } from 'vite-plus/test';
import {
    errorDeLista,
    lineas,
    normalizarMisBarrios,
    pestanaRecordada,
    recordarPestana,
} from '@/lib/consultas';
import type { MisBarrios } from '@/types/consultas';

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

describe('normalizarMisBarrios (RF-CON-12)', () => {
    it('lo descargado con la versión anterior responde con sus claves y los textos', () => {
        const anterior = {
            consultas: [
                {
                    id: 1,
                    nombre: 'Sondeo',
                    barrios: [],
                    preguntas: [
                        {
                            campo: 'intencion',
                            titulo: '¿Por quién?',
                            opciones: ['Ana', 'Beto'],
                        },
                    ],
                },
            ],
        } as unknown as MisBarrios;

        expect(normalizarMisBarrios(anterior).consultas[0]?.preguntas).toEqual([
            {
                id: 'intencion',
                texto: '¿Por quién?',
                opciones: [
                    { id: 'Ana', texto: 'Ana' },
                    { id: 'Beto', texto: 'Beto' },
                ],
            },
        ]);
    });

    it('lo nuevo queda igual', () => {
        const nuevo: MisBarrios = {
            consultas: [
                {
                    id: 1,
                    nombre: 'Sondeo',
                    barrios: [],
                    preguntas: [
                        {
                            id: 5,
                            texto: '¿Por quién?',
                            opciones: [{ id: 9, texto: 'Ana' }],
                        },
                    ],
                },
            ],
        };

        expect(normalizarMisBarrios(nuevo)).toEqual(nuevo);
    });
});

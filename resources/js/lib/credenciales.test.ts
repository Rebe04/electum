import { describe, expect, it } from 'vite-plus/test';
import { BOM, CSV_CREDENCIALES, csvCredenciales } from '@/lib/credenciales';

const fila = {
    codigo: 'L-001',
    nombre: 'Ana Pérez',
    rol: 'Líder',
    usuario: 'L-001',
    clave: 'abcde-23456',
};

describe('RF-USU-04 CSV de credenciales', () => {
    it('empieza con BOM, separa con ; y termina cada fila con CRLF', () => {
        expect(csvCredenciales([fila])).toBe(
            BOM +
                '"Código";"Nombre";"Rol";"Usuario";"Contraseña temporal"\r\n' +
                '"L-001";"Ana Pérez";"Líder";"L-001";"abcde-23456"\r\n',
        );
    });

    it('duplica las comillas dentro de un valor y conserva el separador', () => {
        const csv = csvCredenciales([
            { ...fila, nombre: 'Ana "la Mona"; Pérez' },
        ]);

        expect(csv).toContain('"Ana ""la Mona""; Pérez"');
    });

    it('protege contra fórmulas los valores que empiezan por = + - @, tabulación o retorno', () => {
        const nombres = ['=1+1', '+57', '-2', '@SUMA', '\tA', '\rB'];
        const csv = csvCredenciales(
            nombres.map((nombre) => ({ ...fila, nombre })),
        );

        for (const nombre of nombres) {
            expect(csv).toContain(`"'${nombre}"`);
        }
    });

    it('no toca un valor con guion en medio', () => {
        expect(csvCredenciales([fila])).toContain('"L-001"');
    });

    it('la marca BOM es U+FEFF', () => {
        expect(BOM.codePointAt(0)).toBe(0xfeff);
    });

    it('nombra el archivo credenciales-usuarios.csv', () => {
        expect(CSV_CREDENCIALES).toBe('credenciales-usuarios.csv');
    });
});

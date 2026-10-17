// RF-USU-04: credenciales de la carga masiva, descargadas en el navegador (nunca vuelven al servidor).
import type { CredencialCreada } from '@/types/usuarios';

export const CSV_CREDENCIALES = 'credenciales-usuarios.csv';

/** Marca UTF-8 para que Excel lea bien las tildes (sin escribirla literal: es invisible). */
export const BOM = String.fromCharCode(0xfeff);

const ENCABEZADOS = [
    'Código',
    'Nombre',
    'Rol',
    'Usuario',
    'Contraseña temporal',
];

/** Un valor que empieza así lo tomaría Excel como fórmula: se antepone una comilla simple. */
const FORMULA = /^[=+\-@\t\r]/;

function celda(valor: string): string {
    const seguro = FORMULA.test(valor) ? `'${valor}` : valor;

    return `"${seguro.replaceAll('"', '""')}"`;
}

/** CSV para Excel en español: BOM (UTF-8), `;` como separador, comillas y CRLF. */
export function csvCredenciales(filas: CredencialCreada[]): string {
    const lineas = [
        ENCABEZADOS,
        ...filas.map((f) => [f.codigo, f.nombre, f.rol, f.usuario, f.clave]),
    ].map((valores) => valores.map(celda).join(';'));

    return `${BOM}${lineas.join('\r\n')}\r\n`;
}

export function descargarCredenciales(filas: CredencialCreada[]): void {
    const url = URL.createObjectURL(
        new Blob([csvCredenciales(filas)], { type: 'text/csv;charset=utf-8' }),
    );
    const enlace = document.createElement('a');

    enlace.href = url;
    enlace.download = CSV_CREDENCIALES;
    enlace.click();
    URL.revokeObjectURL(url);
}

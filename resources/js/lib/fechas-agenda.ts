// Fechas de la agenda (RF-AGE-02): cadenas locales AAAA-MM-DD y AAAA-MM, sin zonas horarias (el
// servidor ya las manda en hora de Colombia). Se calculan en UTC para que el navegador no las mueva.

function utc(fecha: string): Date {
    const [a, m, d] = fecha.split('-').map(Number);

    return new Date(Date.UTC(a, m - 1, d ?? 1));
}

function formato(fecha: string, opciones: Intl.DateTimeFormatOptions): string {
    return new Intl.DateTimeFormat('es-CO', {
        ...opciones,
        timeZone: 'UTC',
    }).format(utc(fecha));
}

function mayuscula(texto: string): string {
    return texto.charAt(0).toUpperCase() + texto.slice(1);
}

/** AAAA-MM-DD + n días. */
export function sumarDias(fecha: string, dias: number): string {
    const dia = utc(fecha);
    dia.setUTCDate(dia.getUTCDate() + dias);

    return dia.toISOString().slice(0, 10);
}

/** Los días de `desde` a `hasta`, ambos incluidos. */
export function diasEntre(desde: string, hasta: string): string[] {
    const dias: string[] = [];

    for (let dia = desde; dia <= hasta; dia = sumarDias(dia, 1)) {
        dias.push(dia);
    }

    return dias;
}

/** AAAA-MM de una fecha. */
export function mesDe(fecha: string): string {
    return fecha.slice(0, 7);
}

/** AAAA-MM + n meses. */
export function sumarMeses(mes: string, meses: number): string {
    const dia = utc(`${mes}-01`);
    dia.setUTCMonth(dia.getUTCMonth() + meses);

    return dia.toISOString().slice(0, 7);
}

/** "Octubre de 2026". */
export function nombreMes(mes: string): string {
    return mayuscula(formato(`${mes}-01`, { month: 'long', year: 'numeric' }));
}

/** "Jueves, 22 de oct". */
export function nombreDia(fecha: string): string {
    return mayuscula(
        formato(fecha, { weekday: 'long', day: 'numeric', month: 'short' }),
    );
}

/** "22 de octubre de 2026". */
export function fechaLarga(fecha: string): string {
    return formato(fecha, { day: 'numeric', month: 'long', year: 'numeric' });
}

/** "19 de octubre al 25 de octubre de 2026". */
export function rangoSemana(lunes: string): string {
    return `${formato(lunes, { day: 'numeric', month: 'long' })} al ${fechaLarga(sumarDias(lunes, 6))}`;
}

/** Iniciales de los días, de lunes a domingo. */
export const DIAS_SEMANA = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];

/** Nombres cortos de los días, de lunes a domingo. */
export const DIAS_SEMANA_CORTOS = [
    'Lun',
    'Mar',
    'Mié',
    'Jue',
    'Vie',
    'Sáb',
    'Dom',
];

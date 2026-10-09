/**
 * ¿La URL actual (`page.url`, con query) pertenece a la pantalla `href`? Coincide la ruta
 * exacta o una subruta (`/usuarios/12`), nunca un prefijo de otra palabra (`/registrar`).
 */
export function esActual(href: string, url: string): boolean {
    const ruta = new URL(href, 'http://x').pathname;
    const actual = new URL(url, 'http://x').pathname;

    return actual === ruta || actual.startsWith(`${ruta}/`);
}

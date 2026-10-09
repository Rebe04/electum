/**
 * ¿La URL actual (`page.url`, con query) pertenece a la pantalla `href`? Coincide la ruta
 * exacta o una subruta (`/usuarios/12`), nunca un prefijo de otra palabra (`/registrar`).
 */
export function esActual(href: string, url: string): boolean {
    // Sin la barra final: '/registros/' es la misma pantalla que '/registros'.
    const ruta = new URL(href, 'http://x').pathname.replace(/\/+$/, '');
    const actual = new URL(url, 'http://x').pathname.replace(/\/+$/, '');

    return actual === ruta || actual.startsWith(`${ruta}/`);
}

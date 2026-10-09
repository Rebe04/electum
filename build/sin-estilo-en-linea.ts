import type { Plugin } from 'vite';

type Paquete = { nombre: string; archivo: RegExp };

/** Paquetes que insertan su CSS con un <style> sin nonce; su CSS se importa en app.css. */
export const PAQUETES_CON_ESTILO: Paquete[] = [
    {
        nombre: 'sonner',
        archivo: /[\\/]node_modules[\\/]sonner[\\/]dist[\\/]index\.mjs$/,
    },
    {
        nombre: 'vaul',
        archivo: /[\\/]node_modules[\\/]vaul[\\/]dist[\\/]index\.mjs$/,
    },
];

/**
 * La CSP (sin 'unsafe-inline') bloquea el <style> sin nonce que sonner y vaul crean al
 * importarse. Se quita la llamada que lo inserta; si una versión nueva la cambia, o si un
 * paquete esperado no pasó por la compilación, la compilación falla en lugar de romper la
 * CSP sin avisar (RNF-04, doc 06 §7).
 *
 * Solo se aplica en `vp build` (`apply: 'build'`): en `vp dev` (y en Vitest) Vite
 * pre-empaqueta node_modules sin pasar por `transform`, así que la comprobación de
 * `buildEnd` fallaría siempre. El build de producción, que es el que se sirve con la CSP,
 * sí pasa cada módulo por aquí (lo verifica tests/Feature/Acceso/CabecerasTest.php).
 */
export function sinEstiloEnLinea(paquetes: Paquete[]): Plugin {
    const llamada = /__insertCSS\("(?:[^"\\]|\\.)*"\);?/g;
    const vistos = new Set<string>();

    return {
        name: 'sin-estilo-en-linea',
        enforce: 'pre',
        apply: 'build',
        buildStart() {
            vistos.clear();
        },
        transform(code, id) {
            const paquete = paquetes.find((p) => p.archivo.test(id));

            if (!paquete) {
                return null;
            }

            const llamadas = code.match(llamada)?.length ?? 0;

            if (llamadas !== 1) {
                this.error(
                    `${paquete.nombre}: se esperaba 1 llamada a __insertCSS y hay ${llamadas}. Revise el plugin sinEstiloEnLinea.`,
                );
            }

            vistos.add(paquete.nombre);

            return { code: code.replace(llamada, ''), map: null };
        },
        buildEnd(error) {
            // Si la compilación ya falló por otra causa, no se tapa ese error.
            // Con `vp build --watch` las recompilaciones reusan transformaciones en caché y no
            // vuelven a pasar por `transform`: esta comprobación vale para compilaciones completas.
            if (error) {
                return;
            }

            const faltan = paquetes
                .filter((p) => !vistos.has(p.nombre))
                .map((p) => p.nombre);

            if (faltan.length > 0) {
                this.error(
                    `sinEstiloEnLinea: no pasó por la compilación ${faltan.join(', ')}. Si ya no se usa, quítelo de PAQUETES_CON_ESTILO.`,
                );
            }
        },
    };
}

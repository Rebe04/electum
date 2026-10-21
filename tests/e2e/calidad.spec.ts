import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// F14 (doc 07): cero violaciones de la CSP y ningún error en la consola en todas las pantallas
// de cada rol (RNF-03), y revisión de accesibilidad con axe (WCAG 2.1 AA, RNF-06) en las pantallas
// que pide el plan. Corre sobre los datos del E2eSeeder.

const PANTALLAS: Record<string, string[]> = {
    'A-900': [
        '/inicio',
        '/registrar',
        '/registros',
        '/duplicados',
        '/testigos',
        '/dia-e',
        '/informes',
        '/mapa',
        '/almacen',
        '/almacen/insumos',
        '/almacen/mapa',
        '/agenda',
        '/agenda/informe',
        '/consultas',
        '/usuarios',
        '/listas',
        '/auditoria',
        '/cuenta',
    ],
    'C-900': [
        '/inicio',
        '/registrar',
        '/registros',
        '/duplicados',
        '/testigos',
        '/dia-e',
        '/informes',
        '/mapa',
        '/usuarios',
        '/cuenta',
    ],
    'L-900': ['/inicio', '/registrar', '/registros', '/informes', '/cuenta'],
    'T-900': ['/mesas', '/cuenta'],
    'E-900': ['/mis-barrios', '/cuenta'],
    'ALM-900': [
        '/almacen',
        '/almacen/entrada',
        '/almacen/entrega',
        '/almacen/devolucion',
        '/almacen/movimientos',
        '/ayuda',
        '/cuenta',
    ],
    'AG-900': ['/agenda', '/ayuda', '/cuenta'],
    'CAN-900': [
        '/inicio',
        '/registros',
        '/informes',
        '/dia-e',
        '/mapa',
        '/almacen',
        '/almacen/movimientos',
        '/almacen/mapa',
        '/agenda',
        '/agenda/informe',
        '/consultas',
        '/ayuda',
        '/cuenta',
    ],
};

/** Pantallas con revisión de accesibilidad (doc 07 F14, tarea 3) y quién las ve. */
const ACCESIBILIDAD: [string, string][] = [
    ['C-900', '/registrar'],
    ['C-900', '/registros'],
    ['C-900', '/mapa'],
    ['C-900', '/dia-e'],
    ['T-900', '/mesas'],
    ['E-900', '/mis-barrios'],
    ['A-900', '/consultas'],
    ['ALM-900', '/almacen'],
    ['ALM-900', '/almacen/entrega'],
    ['AG-900', '/agenda'],
    ['A-900', '/agenda/informe'],
];

async function vigilar(page: Page): Promise<string[]> {
    const errores: string[] = [];
    page.on('console', (m) => {
        if (m.type() === 'error') {
            errores.push(`consola: ${m.text()}`);
        }
    });
    page.on('pageerror', (e) => errores.push(`página: ${e.message}`));
    await page.addInitScript(() => {
        document.addEventListener('securitypolicyviolation', (e) => {
            console.error(`CSP: ${e.violatedDirective} ${e.blockedURI}`);
        });
    });

    return errores;
}

async function ingresar(page: Page, usuario: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill(usuario);
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

/** Hallazgos de axe con el nivel WCAG 2.1 AA, en una línea por regla. */
async function accesibilidad(page: Page): Promise<string[]> {
    const { violations } = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
        .analyze();

    return violations.map(
        (v) =>
            `${v.id} (${v.impact}): ${v.nodes
                .map((n) => n.target.join(' '))
                .slice(0, 3)
                .join(' | ')}`,
    );
}

for (const [usuario, pantallas] of Object.entries(PANTALLAS)) {
    test(`${usuario}: ninguna pantalla viola la CSP ni da errores en la consola`, async ({
        page,
    }) => {
        const errores = await vigilar(page);
        await ingresar(page, usuario);

        for (const ruta of pantallas) {
            await page.goto(ruta);
            await page.waitForLoadState('networkidle');
            expect.soft(errores, `en ${ruta}`).toEqual([]);
            errores.length = 0;
        }
    });
}

test('ingreso: accesibilidad', async ({ page }) => {
    await page.goto('/login');
    expect(await accesibilidad(page)).toEqual([]);
});

for (const [usuario, ruta] of ACCESIBILIDAD) {
    test(`${ruta} (${usuario}): accesibilidad`, async ({ page }) => {
        await ingresar(page, usuario);
        await page.goto(ruta);
        await page.waitForLoadState('networkidle');
        expect(await accesibilidad(page)).toEqual([]);
    });
}

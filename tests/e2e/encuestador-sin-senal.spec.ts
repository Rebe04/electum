import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-CON-11 y RF-CON-12 (doc 07 F19, DoD extra): el encuestador hace una consulta con señal,
// pierde la señal, hace dos más (quedan en el celular) y al volver la señal se envían solas, sin
// duplicados. Después el administrador recorre la consulta (RF-CON-02…10) en el celular y en
// escritorio. En todo el recorrido no puede haber errores en la consola (incluida la CSP).

test.describe.configure({ mode: 'serial' });

/** Errores de la consola, sin los de red esperados mientras no hay señal. */
function vigilarConsola(page: Page): string[] {
    const errores: string[] = [];
    page.on('console', (mensaje) => {
        if (
            mensaje.type() === 'error' &&
            !mensaje.text().includes('ERR_INTERNET_DISCONNECTED')
        ) {
            errores.push(mensaje.text());
        }
    });
    page.on('pageerror', (error) => errores.push(error.message));

    return errores;
}

async function capturar(page: Page, nombre: string): Promise<void> {
    if (process.env.CAPTURAS) {
        await page.screenshot({
            path: `${process.env.CAPTURAS}/${nombre}.png`,
            fullPage: true,
        });
    }
}

async function consultar(page: Page): Promise<void> {
    await page.getByRole('button', { name: '+ Nueva consulta' }).click();
    await expect(
        page.getByText(/no le pedimos nombre, cédula ni teléfono/),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByRole('button', { name: 'Iniciar consulta' }).click();

    for (const opcion of [
        'Lista A',
        'Ninguna',
        'Puede cambiar',
        'Vías',
        '30–44',
    ]) {
        await page.getByRole('radio', { name: opcion, exact: true }).click();
    }

    await expect(
        page.getByRole('heading', { name: 'Revise y guarde' }),
    ).toBeVisible();
    await capturar(page, 'consulta-revision');
    await page.getByRole('button', { name: 'Guardar consulta' }).click();
}

test('el encuestador consulta con y sin señal, y lo guardado se envía solo al volver la señal', async ({
    page,
    context,
}) => {
    const errores = vigilarConsola(page);
    await page.goto('/login');
    await page.getByLabel('Usuario').fill('E-900');
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();

    await expect(page).toHaveURL(/\/mis-barrios$/);
    await expect(
        page.getByRole('heading', { name: 'Consulta: Sondeo E2E' }),
    ).toBeVisible();
    await expect(page.getByText('Mi avance: 0 de 30')).toBeVisible();
    await capturar(page, 'mis-barrios');

    // Con señal.
    await consultar(page);
    await expect(
        page.getByText('✓ Consulta guardada · Barrio E2E'),
    ).toBeVisible();
    // Exacto: mientras se envía dice "(1 sin enviar)"; primero queda guardada en el celular.
    await expect(
        page.getByText('Mi avance: 1 de 30', { exact: true }),
    ).toBeVisible();

    // Sin señal: dos consultas quedan en el celular.
    await context.setOffline(true);
    await consultar(page);
    await consultar(page);
    await expect(
        page.getByText(
            '2 consulta(s) guardada(s) en este celular esperando señal. Se enviarán solas.',
        ),
    ).toBeVisible();
    await expect(
        page.getByText('Mi avance: 3 de 30 (2 sin enviar)'),
    ).toBeVisible();
    await capturar(page, 'mis-barrios-pendientes');

    // Vuelve la señal: se envían solas.
    await context.setOffline(false);
    await expect(
        page.getByText('✓ 2 consulta(s) guardada(s) enviada(s)'),
    ).toBeVisible({ timeout: 30_000 });
    await expect(
        page.getByText('Mi avance: 3 de 30', { exact: true }),
    ).toBeVisible();

    // Sin duplicados: el servidor cuenta 3.
    const datos = (await (
        await page.request.get('/mis-barrios/datos', {
            headers: { Accept: 'application/json' },
        })
    ).json()) as { consultas: { barrios: { hechas: number }[] }[] };
    expect(datos.consultas[0]?.barrios[0]?.hechas).toBe(3);

    // RF-CON-12: con señal débil el envío se queda colgado; se cierra la app y nada se pierde.
    await page.route('**/mis-barrios/respuestas', () => undefined);
    await consultar(page);
    await expect(
        page.getByText('✓ Consulta guardada · Barrio E2E').last(),
    ).toBeVisible();
    await page.unroute('**/mis-barrios/respuestas');
    await page.reload();
    await expect(
        page.getByText('Mi avance: 4 de 30', { exact: true }),
    ).toBeVisible({
        timeout: 30_000,
    });

    // RF-CON-11: se cierra la app a mitad de la consulta y se continúa donde iba.
    await page.getByRole('button', { name: '+ Nueva consulta' }).click();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByRole('button', { name: 'Iniciar consulta' }).click();
    await page.getByRole('radio', { name: 'Lista A', exact: true }).click();
    await page.getByRole('radio', { name: 'Ninguna', exact: true }).click();
    await expect(page.getByText('Pregunta 3 de 5')).toBeVisible();
    await page.reload();
    await expect(
        page.getByText('Tiene una consulta sin terminar en Barrio E2E.'),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByText('Pregunta 3 de 5')).toBeVisible();

    for (const opcion of ['Puede cambiar', 'Vías', '30–44']) {
        await page.getByRole('radio', { name: opcion, exact: true }).click();
    }

    await page.getByRole('button', { name: 'Guardar consulta' }).click();
    await expect(
        page.getByText('Mi avance: 5 de 30', { exact: true }),
    ).toBeVisible();
    await expect(page.getByText(/consulta sin terminar/)).toHaveCount(0);

    expect(errores).toEqual([]);
});

async function ingresar(page: Page, usuario: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill(usuario);
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

for (const [dispositivo, ancho] of [
    ['celular', 360],
    ['escritorio', 1280],
] as const) {
    test(`el administrador recorre las pestañas de la consulta (${dispositivo})`, async ({
        browser,
    }) => {
        const contexto = await browser.newContext({
            viewport: { width: ancho, height: 800 },
        });
        const page = await contexto.newPage();
        const errores = vigilarConsola(page);
        await ingresar(page, 'A-900');

        await page.goto('/consultas');
        await expect(
            page.getByRole('heading', { name: 'Consultas internas' }),
        ).toBeVisible();
        await expect(
            page.getByText(
                '5 de 30 consultas · 1 encuestador(es) · 5 pregunta(s)',
            ),
        ).toBeVisible();
        await capturar(page, `consultas-${dispositivo}`);
        await page.getByRole('link', { name: 'Abrir' }).click();

        await expect(
            page.getByText('Uso interno — No publicar').first(),
        ).toBeVisible();
        await expect(page.getByText('Consultas recibidas')).toBeVisible();
        await capturar(page, `campo-${dispositivo}`);
        const pestanas = page.getByRole('navigation', {
            name: 'Pestañas de la consulta',
        });

        await pestanas.getByRole('link', { name: 'Resultados' }).click();
        await expect(page.getByText('Consultas válidas')).toBeVisible();
        await expect(
            page.getByText(/Con menos de 100 consultas/),
        ).toBeVisible();
        await capturar(page, `resultados-${dispositivo}`);

        await pestanas.getByRole('link', { name: 'Mapa', exact: true }).click();
        await expect(page.getByText('Quién va adelante')).toBeVisible();
        await capturar(page, `mapa-${dispositivo}`);

        await pestanas.getByRole('link', { name: 'Barrios y metas' }).click();
        await expect(page.getByText('Meta total: 30 consultas')).toBeVisible();
        await capturar(page, `metas-${dispositivo}`);

        await pestanas.getByRole('link', { name: 'Configuración' }).click();
        await expect(
            page.getByRole('button', { name: 'Guardar cambios' }),
        ).toBeVisible();
        await capturar(page, `configuracion-${dispositivo}`);

        // Sin desbordes horizontales en ninguna pestaña.
        const desborde = await page.evaluate(
            () => document.documentElement.scrollWidth - window.innerWidth,
        );
        expect(desborde).toBeLessThanOrEqual(0);
        expect(errores).toEqual([]);
        await contexto.close();
    });
}

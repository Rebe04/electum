import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-CON-11 y RF-CON-12 (doc 07 F19, DoD extra): el encuestador hace una consulta con señal,
// pierde la señal, hace dos más (quedan en el celular) y al volver la señal se envían solas, sin
// duplicados. En todo el recorrido no puede haber errores en la consola (incluida la CSP).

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
    await expect(page.getByText('Mi avance: 1 de 30')).toBeVisible();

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
    expect(errores).toEqual([]);
});

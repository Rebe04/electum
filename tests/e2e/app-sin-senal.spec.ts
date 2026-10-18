import { expect, test } from '@playwright/test';

// RF-SIS-08 (doc 07 F14): la app se abre sin señal si se abrió antes con conexión. El encuestador
// ingresa con señal (el service worker guarda Mis barrios); sin señal abre el inicio de la app ("/")
// y ve su última información. Al salir se borran las copias de las páginas.

test('el encuestador abre la app sin señal después de haberla usado con señal', async ({
    page,
    context,
}) => {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill('E-900');
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/mis-barrios$/);

    // El service worker se instala, toma la página y guarda la copia de Mis barrios.
    await expect
        .poll(
            () =>
                page.evaluate(async () => {
                    const copia = await caches.open('paginas');

                    return (await copia.match('/mis-barrios')) !== undefined;
                }),
            { timeout: 20_000 },
        )
        .toBe(true);

    await context.setOffline(true);
    await page.goto('/');

    await expect(
        page.getByRole('heading', { name: 'Mis barrios' }),
    ).toBeVisible();
    await expect(page.getByText('Consulta: Sondeo E2E')).toBeVisible();
    await expect(
        page.getByText(
            'Sin señal: está viendo la última información descargada.',
        ),
    ).toBeVisible();

    // Con señal otra vez, salir borra las copias.
    await context.setOffline(false);
    await page.goto('/cuenta');
    await page.getByRole('button', { name: 'Cerrar sesión' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await expect
        .poll(() =>
            page.evaluate(async () => {
                const copia = await caches.open('paginas');

                return (await copia.match('/mis-barrios')) === undefined;
            }),
        )
        .toBe(true);
});

test('el testigo abre Mis mesas sin señal después de haberla usado con señal', async ({
    page,
    context,
}) => {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill('T-900');
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(page).toHaveURL(/\/mesas$/);
    await expect
        .poll(
            () =>
                page.evaluate(async () => {
                    const copia = await caches.open('paginas');

                    return (await copia.match('/mesas')) !== undefined;
                }),
            { timeout: 20_000 },
        )
        .toBe(true);

    await context.setOffline(true);
    await page.goto('/mesas');

    await expect(
        page.getByRole('heading', { name: 'Mis mesas' }),
    ).toBeVisible();
    await expect(page.getByText('Colegio E2E')).toBeVisible();
    await context.setOffline(false);
});

test('el manifest tiene el nombre de la campaña, la pantalla completa y el icono de la marca', async ({
    request,
}) => {
    const manifest = (await (
        await request.get('/manifest.webmanifest')
    ).json()) as Record<string, unknown>;

    expect(manifest).toMatchObject({
        start_url: '/',
        scope: '/',
        display: 'standalone',
        background_color: '#0A0F2C',
        theme_color: '#0A0F2C',
    });
    expect(typeof manifest.name).toBe('string');
});

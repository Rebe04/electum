import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-DIA-04 y RF-DIA-05 (doc 07 F12, DoD extra): el testigo reporta con señal, pierde la señal,
// reporta otra mesa (queda en el celular) y al volver la señal se envía sola, sin duplicados.
// Después la coordinación ve las dos mesas en el tablero y abre el E-14 (doc 08 §6, flujos 4 y 5).
// En todo el recorrido no puede haber errores en la consola (incluidas violaciones de la CSP).

test.describe.configure({ mode: 'serial' });

// PNG de 2 × 2 px: el navegador lo pasa por el lienzo y lo envía como JPEG.
const FOTO = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP4z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==',
    'base64',
);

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

/** Captura para revisar a mano la pantalla (solo si se pide con CAPTURAS=carpeta). */
async function capturar(page: Page, nombre: string): Promise<void> {
    if (process.env.CAPTURAS) {
        await page.screenshot({
            path: `${process.env.CAPTURAS}/${nombre}.png`,
            fullPage: true,
        });
    }
}

async function ingresar(page: Page, usuario: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill(usuario);
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

async function llenarMesa(page: Page, mesa: number): Promise<void> {
    await page
        .getByRole('button', { name: new RegExp(`Mesa ${mesa}\\b`) })
        .click();
    await expect(
        page.getByRole('heading', { name: `Mesa ${mesa}` }),
    ).toBeVisible();
    await page.getByTestId('foto-camara').setInputFiles({
        name: 'e14.png',
        mimeType: 'image/png',
        buffer: FOTO,
    });
    await expect(
        page.getByAltText('Foto del formulario E-14 que se va a enviar'),
    ).toBeVisible();

    for (const [campo, valor] of [
        ['Total votos en la urna', '90'],
        ['Lista A', '50'],
        ['Lista B', '30'],
        ['Votos en blanco', '5'],
        ['Votos nulos', '3'],
        ['Votos no marcados', '2'],
    ]) {
        await page.getByLabel(campo, { exact: true }).fill(valor);
    }

    await expect(
        page.getByText('✓ La suma (90) coincide con los votos en la urna.'),
    ).toBeVisible();
    await capturar(page, `formulario-mesa-${mesa}`);
    await page.getByRole('button', { name: 'Enviar reporte' }).click();
}

test('el testigo reporta con y sin señal, y lo pendiente se envía solo al volver la señal', async ({
    page,
    context,
}) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'T-900');
    await expect(
        page.getByRole('heading', { name: 'Mis mesas' }),
    ).toBeVisible();
    await capturar(page, 'mis-mesas');

    // Con señal.
    await llenarMesa(page, 1);
    await expect(page.getByText('✓ Mesa 1 enviada')).toBeVisible();
    await expect(page.getByRole('button', { name: /Mesa 1\b/ })).toContainText(
        'Enviada',
    );

    // Sin señal: queda guardado en el celular.
    await context.setOffline(true);
    await llenarMesa(page, 2);
    await expect(
        page.getByText(/Sin señal: el reporte quedó guardado en este celular/),
    ).toBeVisible();
    await expect(page.getByRole('button', { name: /Mesa 2\b/ })).toContainText(
        'Pendiente de envío',
    );
    await expect(
        page.getByText(/1 reporte\(s\) guardado\(s\) en este celular/),
    ).toBeVisible();
    await capturar(page, 'mis-mesas-pendiente');

    // Vuelve la señal: se envía solo.
    await context.setOffline(false);
    await expect(
        page.getByText('1 reporte(s) pendiente(s) enviado(s)'),
    ).toBeVisible({ timeout: 30_000 });
    await expect(page.getByRole('button', { name: /Mesa 2\b/ })).toContainText(
        'Enviada',
    );

    // Sin duplicados: un reporte por mesa.
    const datos = (await (
        await page.request.get('/mis-mesas', {
            headers: { Accept: 'application/json' },
        })
    ).json()) as {
        reportes: { mesa: number }[];
    };
    expect(datos.reportes.map((r) => r.mesa)).toEqual([1, 2]);
    expect(errores).toEqual([]);
});

test('la coordinación ve las dos mesas en el tablero y abre el E-14', async ({
    page,
}) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'C-900');
    await page.goto('/dia-e');

    await expect(
        page.getByRole('heading', { name: 'Día de la elección' }),
    ).toBeVisible();
    await expect(page.getByText('2 / 3')).toBeVisible();
    await expect(page.getByText('Mesas reportadas (67 %)')).toBeVisible();
    await expect(page.getByText('Reportes recibidos (2)')).toBeVisible();
    await capturar(page, 'tablero');

    await page.getByRole('button', { name: 'Ver E-14' }).first().click();
    const modal = page.getByRole('dialog');
    await expect(modal.getByText(/Colegio E2E · Mesa \d/)).toBeVisible();
    const foto = modal.getByRole('img', { name: /Foto del E-14/ });
    await expect(foto).toBeVisible();
    // La foto privada se entrega a quien la puede ver.
    await expect
        .poll(() => foto.evaluate((img: HTMLImageElement) => img.naturalWidth))
        .toBeGreaterThan(0);
    await capturar(page, 'ver-e14');

    await page.keyboard.press('Escape');
    await expect(modal).toBeHidden();
    await expect(page).toHaveURL(/\/dia-e$/);
    expect(errores).toEqual([]);
});

test('el tablero en escritorio', async ({ browser }) => {
    const contexto = await browser.newContext({
        viewport: { width: 1280, height: 900 },
    });
    const page = await contexto.newPage();
    const errores = vigilarConsola(page);
    await ingresar(page, 'C-900');
    await page.goto('/dia-e');
    await expect(page.getByText('2 / 3')).toBeVisible();
    await capturar(page, 'tablero-escritorio');
    expect(errores).toEqual([]);
    await contexto.close();
});

import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-DIA-04 y RF-DIA-05 (doc 07 F12, DoD extra): el testigo reporta con señal, pierde la señal,
// reporta otra mesa (queda en el celular) y al volver la señal se envía sola, sin duplicados.

// PNG de 2 × 2 px: el navegador lo pasa por el lienzo y lo envía como JPEG.
const FOTO = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP4z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==',
    'base64',
);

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
    await page.getByRole('button', { name: 'Enviar reporte' }).click();
}

test('el testigo reporta con y sin señal, y lo pendiente se envía solo al volver la señal', async ({
    page,
    context,
}) => {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill('T-900');
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await expect(
        page.getByRole('heading', { name: 'Mis mesas' }),
    ).toBeVisible();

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
});

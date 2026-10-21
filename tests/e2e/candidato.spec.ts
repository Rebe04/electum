import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RN-23, RF-CAN (doc 07 F23): el candidato recorre sus pantallas en el celular; ve la información
// de la campaña y ningún botón para cambiarla. Sin errores en la consola (incluida la CSP).

async function ingresar(page: Page): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill('CAN-900');
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

/** Botones o enlaces de cambio que el candidato nunca debe ver. */
const CAMBIOS = [
    '+ Registrar',
    'Importar desde Excel',
    'Registrar persona',
    'Registrar entrada',
    'Entregar',
    'Recibir devolución',
    'Anular',
    'Insumos',
    '+ Nuevo evento',
    '+ Nueva consulta',
    'Editar',
    'Descartar',
    'Eliminar',
];

test('el candidato ve la campaña sin botones para cambiarla', async ({
    page,
}) => {
    const errores: string[] = [];
    page.on('console', (m) => {
        if (m.type() === 'error') {
            errores.push(m.text());
        }
    });
    page.on('pageerror', (e) => errores.push(e.message));

    await ingresar(page);
    await expect(page).toHaveURL(/\/inicio$/);

    for (const ruta of [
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
    ]) {
        await page.goto(ruta);
        await page.waitForLoadState('networkidle');

        for (const texto of CAMBIOS) {
            await expect(
                page
                    .getByRole('main')
                    .getByRole('button', { name: texto, exact: true }),
                `${texto} en ${ruta}`,
            ).toHaveCount(0);
            await expect(
                page
                    .getByRole('main')
                    .getByRole('link', { name: texto, exact: true }),
                `${texto} en ${ruta}`,
            ).toHaveCount(0);
        }
    }

    // Lo que sí puede: descargar el Excel de los informes.
    await page.goto('/informes');
    await expect(
        page.getByRole('link', { name: /Excel/ }).first(),
    ).toBeVisible();

    expect(errores).toEqual([]);
});

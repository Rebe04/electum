import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-ALM (doc 07 F21, DoD): en el celular, el almacenista registra una entrada, entrega a un
// líder y a una persona externa, recibe una devolución y anula un movimiento; el líder confirma
// en "Mis insumos". Sin errores en la consola (incluida la CSP).

test.describe.configure({ mode: 'serial' });

function vigilarConsola(page: Page): string[] {
    const errores: string[] = [];
    page.on('console', (m) => {
        if (m.type() === 'error') {
            errores.push(m.text());
        }
    });
    page.on('pageerror', (e) => errores.push(e.message));

    return errores;
}

async function ingresar(page: Page, usuario: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Usuario').fill(usuario);
    await page.getByLabel('Contraseña', { exact: true }).fill('E2e12345');
    await page.getByRole('button', { name: 'Ingresar' }).click();
    await page.waitForURL((url) => url.pathname !== '/login');
}

async function capturar(page: Page, nombre: string): Promise<void> {
    if (process.env.CAPTURAS) {
        await page.screenshot({
            path: `${process.env.CAPTURAS}/${nombre}.png`,
            fullPage: true,
        });
    }
}

async function buscarCedula(page: Page, cedula: string): Promise<void> {
    await page.getByLabel('Cédula de quien recibe o devuelve').fill(cedula);
    await page.getByRole('button', { name: 'Buscar' }).click();
}

test('el almacenista registra, entrega, recibe y anula desde el celular', async ({
    page,
}) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'ALM-900');

    // Entra a Almacén y solo ve su módulo, Ayuda y Mi cuenta (RN-21).
    await expect(page).toHaveURL(/\/almacen$/);
    await expect(
        page.getByRole('heading', { name: 'Almacén', exact: true }),
    ).toBeVisible();
    await expect(page.getByText('Quedan pocas')).toBeVisible();
    const menu = page.getByRole('navigation', { name: /menú/i }).first();
    await expect(menu.getByRole('link', { name: 'Registrar' })).toHaveCount(0);
    await capturar(page, 'almacen-existencias');

    // Entrada.
    await page.getByRole('link', { name: 'Registrar entrada' }).click();
    await page
        .getByLabel('Insumo 1', { exact: true })
        .selectOption({ index: 2 });
    await page.getByLabel('Cantidad 1', { exact: true }).fill('20');
    await page.getByRole('button', { name: 'Guardar entrada' }).click();
    await expect(page.getByText('Entrada registrada')).toBeVisible();

    // Entrega a un líder, encontrado por su cédula.
    await page.goto('/almacen/entrega');
    await buscarCedula(page, '900.111');
    await expect(page.getByText('Líder E2E')).toBeVisible();
    await expect(page.getByText('Usuario · Líder')).toBeVisible();

    // Recargar conserva la persona; salir sin guardar y volver deja la pantalla vacía (RF-ALM-05).
    await page.reload();
    await expect(page.getByText('Usuario · Líder')).toBeVisible();
    await page.goto('/almacen');
    await page.getByRole('link', { name: 'Entregar' }).click();
    await expect(
        page.getByLabel('Cédula de quien recibe o devuelve'),
    ).toHaveValue('');
    await expect(page.getByText('Usuario · Líder')).toHaveCount(0);
    await buscarCedula(page, '900.111');
    await expect(page.getByText('Líder E2E')).toBeVisible();
    await page
        .getByLabel('Insumo 1', { exact: true })
        .selectOption({ index: 1 });
    await page.getByLabel('Cantidad 1', { exact: true }).fill('10');
    await capturar(page, 'almacen-entrega');
    await page.getByRole('button', { name: 'Guardar entrega' }).click();
    await expect(page.getByText('Entrega registrada')).toBeVisible();

    // Entrega a una persona externa.
    await buscarCedula(page, '777777');
    await expect(
        page.getByText('La cédula 777777 no está registrada.'),
    ).toBeVisible();
    await page.getByLabel('Nombre completo').fill('Persona Externa E2E');
    await page.getByLabel('Teléfono').fill('3001234567');
    await page
        .getByLabel('Insumo 1', { exact: true })
        .selectOption({ index: 1 });
    await page.getByLabel('Cantidad 1', { exact: true }).fill('5');
    await page.getByRole('button', { name: 'Guardar entrega' }).click();
    await expect(page.getByText('Entrega registrada')).toBeVisible();

    // Devolución de la persona externa: ve lo que tiene en su poder.
    await page.goto('/almacen/devolucion');
    await buscarCedula(page, '777777');
    await expect(
        page.getByText('Tiene en su poder: 5 Afiches E2E'),
    ).toBeVisible();
    await page
        .getByLabel('Insumo 1', { exact: true })
        .selectOption({ index: 1 });
    await page.getByLabel('Cantidad 1', { exact: true }).fill('2');
    await page.getByRole('button', { name: 'Guardar devolución' }).click();
    await expect(page.getByText('Devolución registrada')).toBeVisible();

    // Movimientos: anula la devolución.
    await page.goto('/almacen/movimientos');
    await expect(
        page.getByText('Persona Externa E2E · C.C. 777777').first(),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Anular' }).first().click();
    await page.getByLabel('Motivo').fill('Cantidad mal escrita');
    await page
        .getByRole('alertdialog')
        .getByRole('button', { name: 'Anular' })
        .click();
    await expect(page.getByText('Movimiento anulado')).toBeVisible();
    await expect(
        page.getByText('Motivo de la anulación: Cantidad mal escrita'),
    ).toBeVisible();
    await capturar(page, 'almacen-movimientos');

    // Fechas al revés: no filtra y lo dice en el campo Hasta (RF-ALM-07).
    await page.getByLabel('Desde').fill('2026-10-21');
    await page.getByLabel('Hasta').fill('2026-10-20');
    await page.getByRole('button', { name: 'Filtrar' }).click();
    await expect(
        page.getByText('La fecha final no puede ser anterior a la inicial.'),
    ).toBeVisible();

    // Existencias: 100 − 10 − 5 (la devolución quedó anulada).
    await page.goto('/almacen');
    await expect(page.getByText('85 unidades', { exact: true })).toBeVisible();

    expect(errores).toEqual([]);
});

test('el líder confirma en "Mis insumos" lo que recibió', async ({ page }) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'L-900');
    // El líder entra a Registrar; "Mis insumos" ya está en su menú (RF-ALM-09).
    await expect(page).toHaveURL(/\/registrar$/);
    await page.goto('/mis-insumos');
    await expect(
        page.getByRole('heading', { name: 'Mis insumos' }),
    ).toBeVisible();
    await expect(page.getByText('Por confirmar')).toBeVisible();
    await page.getByRole('button', { name: 'Confirmar que recibí' }).click();
    await page
        .getByRole('alertdialog')
        .getByRole('button', { name: 'Confirmar' })
        .click();
    await expect(page.getByText('Entrega confirmada')).toBeVisible();
    await expect(page.getByText(/^Recibido el /)).toBeVisible();
    await capturar(page, 'mis-insumos');

    expect(errores).toEqual([]);
});

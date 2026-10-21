import { expect, test } from '@playwright/test';
import type { Page } from '@playwright/test';

// RF-AGE (doc 07 F22): en el celular, el coordinador de agenda programa un evento, lo
// reprograma y lo cancela; el administrador ve el informe. Sin errores en la consola.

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

/** Fecha local (Colombia) dentro de `dias` días, AAAA-MM-DD. */
function fechaEn(dias: number): string {
    const ahora = new Date(Date.now() + dias * 86_400_000);

    return new Intl.DateTimeFormat('en-CA', {
        timeZone: 'America/Bogota',
    }).format(ahora);
}

test('el coordinador de agenda programa, reprograma y cancela un evento', async ({
    page,
}) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'AG-900');
    await expect(page).toHaveURL(/\/agenda$/);
    await expect(
        page.getByRole('heading', { name: 'Agenda', exact: true }),
    ).toBeVisible();

    await page.getByRole('button', { name: '+ Nuevo evento' }).click();
    await page.getByLabel('Título').fill('Reunión JAC E2E');
    await page.getByLabel('Fecha', { exact: true }).fill(fechaEn(2));
    await page.getByLabel('Hora de inicio').fill('18:00');
    await page.getByLabel('Lugar').fill('Salón comunal E2E');
    await page
        .getByLabel('Responsable')
        .selectOption({ label: 'L-900 · Líder E2E' });
    await capturar(page, 'agenda-nuevo');
    await page.getByRole('button', { name: 'Guardar' }).click();
    await expect(page.getByText('Evento creado')).toBeVisible();

    await page.getByRole('button', { name: /Reunión JAC E2E/ }).click();
    await expect(
        page.getByRole('dialog').getByText('Salón comunal E2E'),
    ).toBeVisible();
    await page.getByRole('button', { name: 'Reprogramar' }).click();
    await page.getByLabel('Nueva fecha').fill(fechaEn(3));
    await page
        .getByRole('dialog')
        .getByRole('button', { name: 'Reprogramar' })
        .click();
    await expect(page.getByText('Evento reprogramado')).toBeVisible();
    await expect(page.getByText('Reprogramada ×1')).toBeVisible();
    await capturar(page, 'agenda-semana');

    // RF-AGE-02: en el celular el mes se despliega con un punto por evento; tocar el día abre su semana.
    const dia = fechaEn(3);
    const [a, m, d] = dia.split('-').map(Number);
    const etiqueta = new Intl.DateTimeFormat('es-CO', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(a, m - 1, d)));
    // Se entra con `mes` en la URL: la visita al día la deja sin él, así se sabe que la página
    // ya se volvió a montar (si no, el detalle que se abra antes se cierra al montarse).
    await page.goto(`/agenda?semana=${dia}&mes=${dia.slice(0, 7)}`);
    const mes = page.getByRole('button', { name: /de \d{4}$/ });
    await expect(mes).toHaveAttribute('aria-expanded', 'false');
    await mes.click();
    await page
        .getByRole('button', { name: `${etiqueta}: 1 evento`, exact: true })
        .click();
    await expect(page).toHaveURL(new RegExp(`\\?semana=${dia}$`));
    await expect(mes).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByText('Reprogramada ×1')).toBeVisible();

    await page.getByRole('button', { name: /Reunión JAC E2E/ }).click();
    await page.getByRole('button', { name: 'Cancelar evento' }).click();
    await page.getByLabel('Motivo').fill('El salón no estaba disponible');
    await page
        .getByRole('alertdialog')
        .getByRole('button', { name: 'Cancelar evento' })
        .click();
    await expect(page.getByText('Evento cancelado')).toBeVisible();
    await expect(page.getByText('Cancelada', { exact: true })).toBeVisible();

    expect(errores).toEqual([]);
});

test('el administrador ve el informe de la agenda', async ({ page }) => {
    const errores = vigilarConsola(page);
    await ingresar(page, 'A-900');

    await page.goto('/agenda');
    await page.getByRole('link', { name: 'Informe' }).click();
    await expect(
        page.getByRole('heading', { name: 'Informe de la agenda' }),
    ).toBeVisible();
    await expect(
        page.getByRole('cell', { name: /L-900 · Líder E2E/ }),
    ).toBeVisible();
    await capturar(page, 'agenda-informe');

    expect(errores).toEqual([]);
});

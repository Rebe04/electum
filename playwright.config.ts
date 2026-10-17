import { defineConfig, devices } from '@playwright/test';

// Pruebas E2E (doc 08): la aplicación real con `php -S` sobre una base aparte
// (`referenciados_e2e`, que se rehace en tests/e2e/preparar.ts). Requiere `npm run build`.
const PUERTO = 8123;
export const BASE_E2E = 'referenciados_e2e';

export const ENTORNO_E2E = {
    APP_ENV: 'e2e',
    APP_URL: `http://127.0.0.1:${PUERTO}`,
    DB_DATABASE: BASE_E2E,
    CACHE_STORE: 'array',
    QUEUE_CONNECTION: 'sync',
    SESSION_SECURE_COOKIE: 'false',
    PHP_CLI_SERVER_WORKERS: '4',
};

export default defineConfig({
    testDir: 'tests/e2e',
    globalSetup: './tests/e2e/preparar.ts',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    // En CI, un `test.only` olvidado hace fallar la corrida en vez de saltarse el resto.
    forbidOnly: Boolean(process.env.CI),
    reporter: 'list',
    use: {
        baseURL: ENTORNO_E2E.APP_URL,
        locale: 'es-CO',
        timezoneId: 'America/Bogota',
        trace: 'retain-on-failure',
    },
    projects: [{ name: 'celular', use: { ...devices['Pixel 7'] } }],
    webServer: {
        // El enrutador de Laravel toma el directorio actual como `public`.
        command: `php -S 127.0.0.1:${PUERTO} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        cwd: 'public',
        url: `${ENTORNO_E2E.APP_URL}/up`,
        env: ENTORNO_E2E,
        reuseExistingServer: false,
        timeout: 60_000,
    },
});

import { execFileSync } from 'node:child_process';
import { BASE_E2E, ENTORNO_E2E } from '../../playwright.config';

/** Base E2E limpia: esquema, datos base y el escenario del testigo (E2eSeeder). */
export default function preparar(): void {
    const env = { ...process.env, ...ENTORNO_E2E };
    const base = execFileSync(
        'php',
        [
            'artisan',
            'tinker',
            "--execute=echo config('database.connections.pgsql.database');",
        ],
        { env, encoding: 'utf8' },
    ).trim();

    // Nunca rehacer otra base (p. ej. si hubiera configuración en caché).
    if (base !== BASE_E2E) {
        throw new Error(`La base E2E debía ser ${BASE_E2E} y es ${base}.`);
    }

    execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], {
        env,
        stdio: 'inherit',
    });
    execFileSync(
        'php',
        ['artisan', 'db:seed', '--class=E2eSeeder', '--force'],
        { env, stdio: 'inherit' },
    );
}

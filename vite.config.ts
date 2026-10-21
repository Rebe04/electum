import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { VitePWA } from 'vite-plugin-pwa';
import { defineConfig, lazyPlugins } from 'vite-plus';
import {
    PAQUETES_CON_ESTILO,
    sinEstiloEnLinea,
} from './build/sin-estilo-en-linea.ts';

export default defineConfig({
    plugins: lazyPlugins(() => [
        sinEstiloEnLinea(PAQUETES_CON_ESTILO),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        // Sin SSR (config/inertia.php): el servidor de desarrollo no intenta pintar en Node.
        inertia({ ssr: false }),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
        // RF-SIS-08 (doc 06 §8): el service worker (resources/js/sw.ts) va en la raíz, con alcance
        // "/", y guarda los archivos de la app; las páginas sin señal y los mapas los maneja él.
        VitePWA({
            strategies: 'injectManifest',
            srcDir: 'resources/js',
            filename: 'sw.ts',
            registerType: 'prompt',
            injectRegister: false,
            outDir: 'public',
            buildBase: '/build/',
            base: '/',
            scope: '/',
            // El manifest lo sirve Laravel (/manifest.webmanifest) con el nombre de la campaña.
            manifest: false,
            injectManifest: {
                globPatterns: ['**/*.{js,css,woff2,svg,png}'],
                // RNF-11: Sentry solo se descarga si la instalación tiene DSN; nunca por adelantado.
                globIgnores: ['**/sentry-*.js'],
            },
            devOptions: { enabled: false },
        }),
    ]),
    build: {
        rolldownOptions: {
            output: {
                // El SDK de Sentry en su propio archivo con nombre fijo, para dejarlo fuera del precache.
                codeSplitting: {
                    groups: [
                        {
                            name: 'sentry',
                            test: /node_modules[\\/]@sentry[\\/]/,
                        },
                    ],
                },
            },
        },
    },
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
                '**/legacy/**',
            ],
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.test.{ts,tsx}', 'build/**/*.test.ts'],
        setupFiles: ['resources/js/test/setup.ts'],
        // Los formularios grandes (Registrar, asignaciones) tardan 2-3 s solos y pasan de 5 s
        // cuando corre toda la suite en paralelo: el límite por defecto daba falsos rojos.
        testTimeout: 15_000,
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'tailwind.config.js',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
            'legacy/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
            'legacy/**',
            'doc/**',
            'CLAUDE.md',
            'database/data/**',
            // Archivos de mapa (doc 04 §7): datos generados, compactos.
            'public/geo/**',
            'lang/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});

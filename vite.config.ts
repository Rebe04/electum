import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import tailwindcss from '@tailwindcss/vite';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import type { Plugin } from 'vite';
import { defineConfig, lazyPlugins } from 'vite-plus';

/**
 * sonner inserta su CSS con un <style> sin nonce al importarse, y la CSP (sin
 * 'unsafe-inline') lo bloquea. Ese CSS se importa en resources/css/app.css y aquí se quita
 * la llamada que lo inserta. Si una versión nueva de sonner cambia esa llamada, la
 * compilación falla en lugar de romper la CSP sin avisar.
 */
function sonnerSinEstiloEnLinea(): Plugin {
    const llamada = /__insertCSS\("(?:[^"\\]|\\.)*"\);?/g;

    return {
        name: 'sonner-sin-estilo-en-linea',
        enforce: 'pre',
        transform(code, id) {
            if (
                !/[\\/]node_modules[\\/]sonner[\\/]dist[\\/]index\.mjs$/.test(
                    id,
                )
            ) {
                return null;
            }

            const llamadas = code.match(llamada)?.length ?? 0;

            if (llamadas !== 1) {
                this.error(
                    `sonner: se esperaba 1 llamada a __insertCSS y hay ${llamadas}. Revise el plugin sonnerSinEstiloEnLinea.`,
                );
            }

            return { code: code.replace(llamada, ''), map: null };
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        sonnerSinEstiloEnLinea(),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        tailwindcss(),
        wayfinder({
            formVariants: true,
        }),
    ]),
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
            'lang/**',
        ],
        sortTailwindcss: {
            functions: ['clsx', 'cn', 'cva'],
            stylesheet: 'resources/css/app.css',
        },
    },
});

import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vite-plus/test';

// jsdom no trae ResizeObserver; Radix lo usa para medir controles (p. ej. Checkbox).
globalThis.ResizeObserver ??= class {
    observe(): void {}
    unobserve(): void {}
    disconnect(): void {}
};

// jsdom no implementa el desplazamiento de la ventana.
window.scrollTo = () => {};

afterEach(() => {
    cleanup();
});

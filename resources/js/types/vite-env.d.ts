/// <reference types="vite/client" />

interface ImportMetaEnv {
    /** RNF-11: DSN de Sentry del navegador; vacío en local y si la instalación no lo usa. */
    readonly VITE_SENTRY_DSN?: string;
}

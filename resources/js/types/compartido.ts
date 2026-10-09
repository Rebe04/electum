// Props compartidas por HandleInertiaRequests y flash de Inertia (doc 03 §7).
export type Rol = 'admin' | 'coordinador' | 'lider' | 'testigo';

/** Usuario actual (`auth.user`): sin contraseña, cédula ni teléfono. */
export type Usuario = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    rol: Rol;
    rol_etiqueta: string;
    cambiar_clave: boolean;
    coordinador: { codigo: string; nombre: string } | null;
};

/** Entrada del menú principal (`menu`, RF-SIS-07). */
export type EntradaMenu = { id: string; titulo: string; href: string };

export type Capacidad =
    | 'registrar'
    | 'supervisar'
    | 'administrar'
    | 'reportar-e14';

/**
 * Una entrada por Gate para el usuario con sesión. `Partial` porque el invitado recibe
 * una lista vacía: sin sesión ninguna capacidad está concedida.
 */
export type Capacidades = Partial<Record<Capacidad, boolean>>;

/** Aviso breve (`Inertia::flash('toast', …)`), en `page.flash.toast`. */
export type Toast = {
    tipo: 'exito' | 'aviso' | 'error';
    mensaje: string;
};

export type AppInfo = {
    nombre: string;
};

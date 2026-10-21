// Props compartidas por HandleInertiaRequests y flash de Inertia (doc 03 §7).
export type Rol =
    | 'admin'
    | 'coordinador'
    | 'lider'
    | 'testigo'
    | 'encuestador'
    | 'almacenista'
    | 'coordinador_agenda'
    | 'candidato';

/** Usuario actual (`auth.user`): sin contraseña, cédula ni teléfono. */
export type Usuario = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    rol: Rol;
    rol_etiqueta: string;
    cambiar_clave: boolean;
    /** Solo el usuario de soporte (RN-20) lo tiene en `true`. */
    soporte: boolean;
    coordinador: { codigo: string; nombre: string } | null;
};

/** Entrada del menú principal (`menu`, RF-SIS-07). */
export type EntradaMenu = { id: string; titulo: string; href: string };

export type Capacidad =
    | 'registrar'
    | 'supervisar'
    | 'administrar'
    | 'reportar-e14'
    | 'encuestar'
    | 'operar-almacen'
    /** Toda la campaña, sin alcance: admin y candidato (RN-23). */
    | 'ver-todo'
    /** El candidato: ve pero no cambia nada (RN-23). */
    | 'solo-lectura';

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
    /** Consulta oficial de puesto y mesa (RF-REF-10). */
    registraduria_url: string;
    /** Si la casilla de autorización de datos es obligatoria (RN-12). */
    autorizacion_datos: boolean;
};

/** Credenciales que se muestran una sola vez (`flash.credenciales`, RF-AUT-07). */
export type Credenciales = { titulo: string; usuario: string; clave: string };

/** Paginador de Laravel tal como llega en las props (`->paginate()`). */
export type Paginador<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

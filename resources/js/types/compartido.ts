// Props compartidas por HandleInertiaRequests (doc 03 §7).
export type Rol = 'admin' | 'coordinador' | 'lider' | 'testigo';

export type Yo = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    rol: Rol;
    cambiar_clave: boolean;
    coordinador: { codigo: string; nombre: string } | null;
};

export type AppInfo = {
    nombre: string;
};

// Props de Usuarios/Index (RF-USU-02, doc 06 §5.7).
import type { Rol } from '@/types/compartido';

/** Roles que se gestionan desde Usuarios (los testigos tienen su módulo). */
export type RolUsuario = Exclude<Rol, 'testigo'>;

export type FilaUsuario = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    telefono: string | null;
    rol: RolUsuario;
    rol_etiqueta: string;
    activo: boolean;
    coordinador: { codigo: string; nombre: string } | null;
    /** ISO 8601 en UTC; `null` si nunca ingresó. */
    ultimo_acceso: string | null;
    cambiar_clave: boolean;
    bloqueado: boolean;
    registros: number;
    lideres: number;
    tiene_ficha: boolean;
    tiene_foto: boolean;
    /** Acciones que permite el servidor a quien mira (UsuarioPolicy, RN-20). */
    puede: { editar: boolean; restablecer: boolean; cerrar_sesiones: boolean };
};

export type FiltrosUsuarios = {
    q: string;
    rol: RolUsuario | null;
    coordinador: number | 'ninguno' | null;
    activo: boolean;
};

export type CoordinadorOpcion = {
    id: number;
    codigo: string;
    nombre: string;
    activo: boolean;
};

/** Usuario creado en una carga masiva, con su clave temporal (`flash.creados`, RF-USU-04). */
export type CredencialCreada = {
    codigo: string;
    nombre: string;
    /** Etiqueta del rol (Líder, Coordinador). */
    rol: string;
    usuario: string;
    clave: string;
};

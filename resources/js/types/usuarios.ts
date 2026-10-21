import type { BarrioOpcion, PuestoOpcion } from '@/types/referidos';
// Props de Usuarios/Index (RF-USU-02, doc 06 §5.7).
import type { Rol } from '@/types/compartido';

/** Roles que se gestionan desde Usuarios (los testigos tienen su módulo). */
export type RolUsuario = Exclude<Rol, 'testigo'>;

/** Roles con ficha (RF-USU-03, RF-FIC-01): todo el equipo menos el administrador y el candidato. */
export const ROLES_CON_FICHA: readonly RolUsuario[] = [
    'lider',
    'coordinador',
    'coordinador_agenda',
    'almacenista',
    'encuestador',
];

/** Los roles que registran personas: su ficha muestra las cifras de sus registros. */
export const ROLES_QUE_REGISTRAN: readonly RolUsuario[] = [
    'lider',
    'coordinador',
];

export type FilaUsuario = {
    id: number;
    codigo: string;
    nombre: string;
    usuario: string;
    telefono: string | null;
    /** Solo de quien recibe los recordatorios de la agenda (RF-AGE-07). */
    correo: string | null;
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
    /** Líder o coordinador sin algún dato obligatorio de la ficha (RF-USU-02). */
    ficha_pendiente: boolean;
    tiene_foto: boolean;
    /** Acciones que permite el servidor a quien mira (UsuarioPolicy, RN-20). */
    puede: {
        editar: boolean;
        restablecer: boolean;
        cerrar_sesiones: boolean;
        /** RF-USU-09: activar o desactivar a otro administrador (sin poder editarlo). */
        estado: boolean;
        /** RF-FIC-01: el admin, de líderes y coordinadores; el coordinador, de sus líderes. */
        ficha: boolean;
    };
};

export type FiltrosUsuarios = {
    q: string;
    rol: RolUsuario | null;
    coordinador: number | 'ninguno' | null;
    activo: boolean;
    /** Solo líderes y coordinadores con la ficha pendiente (`?pendientes=1`). */
    pendientes: boolean;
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

/** Ficha del líder (RF-FIC-02), por recarga parcial de Usuarios. */
export type FichaLider = {
    id: number;
    codigo: string;
    nombre: string;
    rol: RolUsuario;
    rol_etiqueta: string;
    telefono: string | null;
    cedula: string | null;
    municipio_id: number | null;
    municipio: string | null;
    departamento: string | null;
    puesto_id: number | null;
    puesto_texto: string | null;
    puesto: string | null;
    mesa: string | null;
    barrio_id: number | null;
    barrio_texto: string | null;
    barrio: string | null;
    tiene_foto: boolean;
    autorizacion_datos: boolean;
    activo: boolean;
    ficha_actualizada: string | null;
    ultimo_acceso: string | null;
    creado: string;
    coordinador: { codigo: string; nombre: string } | null;
    estadisticas: {
        registros: number;
        sin_mesa: number;
        duplicados: number;
        ultimo_registro: string | null;
    };
    /** Líderes que tienen su cédula como referido activo. */
    como_referido: { codigo: string; nombre: string }[];
};

export type CatalogosFicha = {
    puestos: PuestoOpcion[];
    barrios: BarrioOpcion[];
    municipio_predeterminado: number;
};

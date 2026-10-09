export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Capacidad =
    | 'registrar'
    | 'supervisar'
    | 'administrar'
    | 'reportar-e14';

export type Auth = {
    user: User;
    can: Partial<Record<Capacidad, boolean>>;
};

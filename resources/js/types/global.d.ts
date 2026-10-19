import type { Auth } from '@/types/auth';
import type {
    AppInfo,
    Credenciales,
    EntradaMenu,
    Toast,
} from '@/types/compartido';
import type {
    ImportacionGuardada,
    RevisionImportacion,
} from '@/types/importacion';
import type { PuestosGuardados, RevisionPuestos } from '@/types/listas';
import type { CredencialCreada } from '@/types/usuarios';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            app: AppInfo;
            auth: Auth;
            menu: EntradaMenu[];
        };
        flashDataType: {
            toast?: Toast;
            credenciales?: Credenciales;
            creados?: CredencialCreada[];
            importacion?: RevisionImportacion | ImportacionGuardada;
            importacion_puestos?: RevisionPuestos | PuestosGuardados;
        };
    }
}

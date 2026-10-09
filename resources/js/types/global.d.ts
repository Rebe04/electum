import type { Auth } from '@/types/auth';
import type {
    AppInfo,
    Credenciales,
    EntradaMenu,
    Toast,
} from '@/types/compartido';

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
        };
    }
}

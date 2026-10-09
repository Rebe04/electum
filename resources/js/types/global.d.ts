import type { Auth } from '@/types/auth';
import type { AppInfo, EntradaMenu, Toast } from '@/types/compartido';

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
            sidebarOpen: boolean;
        };
        flashDataType: {
            toast?: Toast;
        };
    }
}

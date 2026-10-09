import type { Auth } from '@/types/auth';
import type { AppInfo, Toast } from '@/types/compartido';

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
            sidebarOpen: boolean;
        };
        flashDataType: {
            toast?: Toast;
        };
    }
}

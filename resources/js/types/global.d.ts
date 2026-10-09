import type { Auth } from '@/types/auth';
import type { AppInfo, Yo } from '@/types/compartido';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            app: AppInfo;
            yo: Yo | null;
            [key: string]: unknown;
        };
    }
}

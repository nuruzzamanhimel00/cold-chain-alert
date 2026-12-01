import type { Auth } from '@/types/auth';
import type { Company } from '@/types/settings';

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
            /** Null only for guests. */
            company: Company;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

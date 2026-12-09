import type { Auth } from '@/types/auth';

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
            // Supermarket tenancy props (see HandleInertiaRequests)
            shops: Array<{ id: number; name: string; slug: string; role: string | null }>;
            currentShop: any;
            currentRole: string | null;
            permissions: string[];
            flash: { success?: string | null; error?: string | null };
            shopConfig: any;
            [key: string]: unknown;
        };
    }
}

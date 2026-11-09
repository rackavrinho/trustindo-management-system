import type { Auth } from '@/types/auth';

import '@inertiajs/core';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Omit<Auth, 'user'> & { user: Auth['user'] | null };
            sidebarOpen: boolean;
            flash: { status?: string; warning?: string };
            [key: string]: unknown;
        };
    }
}

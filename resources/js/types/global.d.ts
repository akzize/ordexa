import type { NavProject } from '@/lib/projects';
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
            currentWorkspace: {
                id: number;
                name: string;
                canUpdate: boolean;
            } | null;
            workspaceNav: {
                projects: NavProject[];
                canCreateProject: boolean;
            } | null;
            locale: string;
            locales: string[];
            translations: Record<string, string>;
            [key: string]: unknown;
        };
    }
}

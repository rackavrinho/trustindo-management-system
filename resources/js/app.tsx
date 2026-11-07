import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

void createInertiaApp({
    title: (title) => {
        const pageTitle = title?.replace(/(?:\s+-\s+App)+$/i, '').trim();

        return pageTitle ? `${pageTitle} - App` : 'App';
    },
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case [
                'settings/profile',
                'settings/security',
                'settings/appearance',
            ].includes(name):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    defaults: {
        prefetch: {
            cacheFor: 5000,
            hoverDelay: 40,
        },
    },
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        delay: 80,
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();

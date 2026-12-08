import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';

function getBranding() {
    const meta = (name: string) =>
        typeof document === 'undefined'
            ? null
            : document.querySelector<HTMLMetaElement>(`meta[name="${name}"]`)
                  ?.content;

    return {
        application: meta('simtrust-application-name') ?? 'SIMTRUST',
        company: meta('simtrust-company-name') ?? 'Trustindo Abadi Makmur',
    };
}

function formatDocumentTitle(title?: string | null) {
    const { application, company } = getBranding();
    const rootTitle = `${application} | ${company}`;
    let pageTitle = title?.trim() ?? '';
    const knownSuffixes = [`| ${application}`, `| ${company}`, '- App'];
    let removedSuffix = true;

    while (removedSuffix) {
        removedSuffix = false;

        for (const suffix of knownSuffixes) {
            if (pageTitle.toLowerCase().endsWith(suffix.toLowerCase())) {
                pageTitle = pageTitle.slice(0, -suffix.length).trimEnd();
                removedSuffix = true;
            }
        }
    }

    if (!pageTitle) return rootTitle;

    const normalizedTitle =
        pageTitle.toLowerCase() === 'login'
            ? 'Masuk'
            : pageTitle.toLowerCase() === 'settings'
              ? 'Pengaturan'
              : pageTitle;

    if (
        [application, company].some(
            (name) => normalizedTitle.toLowerCase() === name.toLowerCase(),
        )
    ) {
        return rootTitle;
    }

    return `${normalizedTitle} | ${application}`;
}

void createInertiaApp({
    title: formatDocumentTitle,
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('documents/'):
                return null;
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

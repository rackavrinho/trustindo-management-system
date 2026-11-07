import { useSyncExternalStore } from 'react';

export type ResolvedAppearance = 'light' | 'dark';
export type Appearance = ResolvedAppearance | 'system';
const nextAppearance: Record<Appearance, Appearance> = {
    system: 'light',
    light: 'dark',
    dark: 'system',
};

export type UseAppearanceReturn = {
    readonly appearance: Appearance;
    readonly resolvedAppearance: ResolvedAppearance;
    readonly updateAppearance: (mode: Appearance) => void;
    readonly cycleAppearance: () => void;
};

const listeners = new Set<() => void>();
let currentAppearance: Appearance = 'system';
let systemMediaQuery: MediaQueryList | null = null;

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const setCookie = (name: string, value: string, days = 365): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;
    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const getStoredAppearance = (): Appearance => {
    if (typeof window === 'undefined') {
        return 'system';
    }

    const storedAppearance = localStorage.getItem('appearance');

    return storedAppearance === 'light' || storedAppearance === 'dark'
        ? storedAppearance
        : 'system';
};

const isDarkMode = (appearance: Appearance): boolean => {
    return appearance === 'dark' || (appearance === 'system' && prefersDark());
};

const applyTheme = (appearance: Appearance): void => {
    if (typeof document === 'undefined') {
        return;
    }

    const isDark = isDarkMode(appearance);

    document.documentElement.classList.toggle('dark', isDark);
    document.documentElement.style.colorScheme = isDark ? 'dark' : 'light';
};

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notify = (): void => {
    listeners.forEach((listener) => listener());
};

const getAppearanceSnapshot = (): string =>
    `${currentAppearance}:${isDarkMode(currentAppearance) ? 'dark' : 'light'}`;

const handleSystemThemeChange = (): void => {
    if (currentAppearance === 'system') {
        applyTheme(currentAppearance);
        notify();
    }
};

const syncSystemThemeListener = (appearance: Appearance): void => {
    if (typeof window === 'undefined') {
        return;
    }

    if (appearance === 'system') {
        if (!systemMediaQuery) {
            systemMediaQuery = window.matchMedia(
                '(prefers-color-scheme: dark)',
            );
            systemMediaQuery.addEventListener(
                'change',
                handleSystemThemeChange,
            );
        }
        return;
    }

    systemMediaQuery?.removeEventListener('change', handleSystemThemeChange);
    systemMediaQuery = null;
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (!localStorage.getItem('appearance')) {
        localStorage.setItem('appearance', 'system');
        setCookie('appearance', 'system');
    }

    currentAppearance = getStoredAppearance();
    syncSystemThemeListener(currentAppearance);
    applyTheme(currentAppearance);
    notify();
}

export function useAppearance(): UseAppearanceReturn {
    const snapshot = useSyncExternalStore(
        subscribe,
        getAppearanceSnapshot,
        () => 'system:light',
    );
    const [appearance, resolvedAppearance] = snapshot.split(':') as [
        Appearance,
        ResolvedAppearance,
    ];

    const updateAppearance = (mode: Appearance): void => {
        currentAppearance = mode;
        syncSystemThemeListener(mode);
        applyTheme(mode);
        notify();

        // Apply the change immediately even if browser storage is unavailable.
        try {
            localStorage.setItem('appearance', mode);
            setCookie('appearance', mode);
        } catch {
            // The current page still uses the selected theme for this session.
        }
    };

    const cycleAppearance = (): void => {
        updateAppearance(nextAppearance[currentAppearance]);
    };

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
        cycleAppearance,
    } as const;
}

import { Monitor, Moon, Sun } from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import type { Appearance } from '@/hooks/use-appearance';

const appearanceLabels: Record<Appearance, string> = {
    light: 'Light',
    dark: 'Dark',
    system: 'System',
};

export function ThemeToggle() {
    const { appearance, updateAppearance } = useAppearance();
    const Icon =
        appearance === 'light' ? Sun : appearance === 'dark' ? Moon : Monitor;
    const label = appearanceLabels[appearance];

    return (
        <button
            type="button"
            aria-label={`Tema: ${label}`}
            title={`Tema: ${label}`}
            onClick={() => updateAppearance(nextAppearance[appearance])}
            className="flex size-9 shrink-0 items-center justify-center rounded-md text-foreground transition-colors hover:bg-accent/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
            data-theme-mode={appearance}
        >
            <Icon size={19} aria-hidden="true" />
        </button>
    );
}

const nextAppearance: Record<Appearance, Appearance> = {
    system: 'light',
    light: 'dark',
    dark: 'system',
};

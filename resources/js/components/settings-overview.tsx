import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { getSettingsNavigation } from '@/lib/settings-navigation';
import type { Auth } from '@/types/auth';

type SettingsOverviewProps = {
    auth: Auth;
};

const cardStyle =
    'group flex min-h-[92px] min-w-0 items-center gap-4 rounded-xl border border-border bg-card p-4 text-left text-card-foreground shadow-[0_2px_10px_-8px_rgba(25,45,85,.24)] transition-[border-color,box-shadow,background-color] duration-200';

export function SettingsOverview({ auth }: SettingsOverviewProps) {
    const categories = getSettingsNavigation(auth, '');

    return (
        <div className="w-full min-w-0 space-y-5 sm:space-y-6">
            <Head title="Pengaturan" />
            <header>
                <h1 className="type-page-title tracking-tight text-foreground">
                    Pengaturan
                </h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Pengaturan organisasi, pengguna, akses, dan audit.
                </p>
            </header>

            <div className="grid min-w-0 grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-2">
                {categories.map((category) => {
                    const Icon = category.icon;
                    const content = (
                        <>
                            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                                <Icon aria-hidden="true" size={20} />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="type-card-title block text-card-foreground">
                                    {category.title}
                                </span>
                                <span className="mt-0.5 block text-xs leading-5 text-muted-foreground">
                                    {category.description}
                                </span>
                                {category.status && (
                                    <span className="mt-0.5 block text-xs font-medium text-muted-foreground">
                                        {category.status}
                                    </span>
                                )}
                            </span>
                            {category.href ? (
                                <ChevronRight
                                    aria-hidden="true"
                                    className="shrink-0 text-muted-foreground transition-colors group-hover:text-primary"
                                    size={18}
                                />
                            ) : (
                                <span
                                    aria-hidden="true"
                                    className="size-[18px] shrink-0"
                                />
                            )}
                        </>
                    );

                    return category.href ? (
                        <Link
                            key={category.id}
                            href={category.href}
                            prefetch="hover"
                            className={`${cardStyle} hover:border-primary/40 hover:shadow-[0_6px_18px_-12px_rgba(63,91,220,.36)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary`}
                        >
                            {content}
                        </Link>
                    ) : (
                        <div
                            key={category.id}
                            aria-disabled="true"
                            className={`${cardStyle} cursor-not-allowed bg-muted/40`}
                        >
                            {content}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

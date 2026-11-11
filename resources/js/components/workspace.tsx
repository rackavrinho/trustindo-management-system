import { Link, router } from '@inertiajs/react';
import { Bot } from 'lucide-react';
import { useEffect } from 'react';
import { cloneElement, isValidElement, useId } from 'react';
import type { ReactNode } from 'react';

export type Department = { id: number; name: string };
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};
export function PageTitle({
    title,
    description,
}: {
    title: string;
    description: string;
}) {
    return (
        <div className="mb-6">
            <h1 className="type-page-title">{title}</h1>
            <p className="mt-2 text-sm text-muted-foreground">{description}</p>
        </div>
    );
}
export function Errors({ errors }: { errors: Record<string, string> }) {
    return Object.keys(errors).length ? (
        <div
            role="alert"
            className="status-error status-error-bg my-4 rounded-lg p-3 text-sm"
        >
            {Object.entries(errors).map(([key, error]) => (
                <p key={key}>{error}</p>
            ))}
        </div>
    ) : null;
}
export function Field({
    label,
    children,
    error,
}: {
    label: string;
    children: ReactNode;
    error?: string;
}) {
    const errorId = useId();
    const control = isValidElement(children)
        ? cloneElement(children, {
              'aria-invalid': error ? true : undefined,
              'aria-describedby': error ? errorId : undefined,
          } as Record<string, unknown>)
        : children;

    return (
        <label className="block">
            <span className="label">{label}</span>
            {control}
            {error && (
                <span
                    id={errorId}
                    className="mt-1 block text-sm text-destructive"
                    role="alert"
                >
                    {error}
                </span>
            )}
        </label>
    );
}
export function Pagination({
    page,
}: {
    page: Omit<Paginated<unknown>, 'data'>;
}) {
    const lastPage = Math.max(page.last_page, 1);
    const pageIsOutOfRange = page.current_page > lastPage;

    useEffect(() => {
        if (!pageIsOutOfRange) {
            return;
        }

        const url = new URL(window.location.href);
        url.searchParams.set('page', String(lastPage));
        router.get(
            `${url.pathname}${url.search}`,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }, [lastPage, pageIsOutOfRange]);

    if (pageIsOutOfRange) {
        return (
            <div className="mt-4 text-sm text-muted-foreground" role="status">
                Membuka halaman terakhir ({lastPage})…
            </div>
        );
    }

    return (
        <div className="mt-4 flex items-center justify-between gap-3 text-sm">
            <span>
                {page.total} data · Halaman {page.current_page} / {lastPage}
            </span>
            <div className="flex gap-4">
                {page.prev_page_url && (
                    <Link
                        href={page.prev_page_url}
                        prefetch="hover"
                        preserveScroll
                    >
                        ← Sebelumnya
                    </Link>
                )}
                {page.next_page_url && (
                    <Link
                        href={page.next_page_url}
                        prefetch="hover"
                        preserveScroll
                    >
                        Berikutnya →
                    </Link>
                )}
            </div>
        </div>
    );
}
export function Agents({ departments }: { departments: Department[] }) {
    return (
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            {departments.map((department) => (
                <div className="panel p-5" key={department.id}>
                    <Bot className="mb-4 text-primary" size={24} />
                    <h3 className="font-semibold">AI {department.name}</h3>
                    <p className="mt-2 text-sm text-muted-foreground">
                        Belum dikonfigurasi
                    </p>
                    <p className="mt-4 text-xs text-muted-foreground">
                        Akses mengikuti izin departemen Anda
                    </p>
                </div>
            ))}
            {!departments.length && (
                <p className="text-sm text-muted-foreground">
                    Departemen belum ditetapkan. Hubungi Super Admin.
                </p>
            )}
        </div>
    );
}

import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { formatMoney, statusLabel } from '@/lib/sales-format';

export type SelectOption = {
    id: number;
    [key: string]: string | number | null;
};

export function SalesRecordHeader({
    title,
    description,
    backHref,
    createHref,
    createLabel,
}: {
    title: string;
    description: string;
    backHref: string;
    createHref?: string;
    createLabel?: string;
}) {
    return (
        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <PageTitle title={title} description={description} />
            <div className="flex gap-2">
                <Button asChild variant="outline">
                    <Link href={backHref}>Kembali</Link>
                </Button>
                {createHref && (
                    <Button asChild>
                        <Link href={createHref}>
                            {createLabel ?? 'Buat Baru'}
                        </Link>
                    </Button>
                )}
            </div>
        </div>
    );
}

export function StatusBadge({ status }: { status: string }) {
    const label =
        (
            {
                active: 'Aktif',
                inactive: 'Tidak aktif',
                recorded: 'Dicatat',
            } as Record<string, string>
        )[status] ?? statusLabel(status);

    return (
        <span className="inline-flex rounded-full border border-divider px-2.5 py-1 text-xs">
            {label}
        </span>
    );
}

export function SnapshotPanel({
    title,
    children,
    data,
}: {
    title: string;
    children?: ReactNode;
    data?: unknown;
}) {
    return (
        <details className="panel p-5">
            <summary className="cursor-pointer list-inside rounded-sm font-semibold outline-offset-4 focus-visible:outline-2 focus-visible:outline-primary">
                {title}
                <span className="ml-2 text-xs font-normal text-muted-foreground">
                    Rincian snapshot teknis
                </span>
            </summary>
            <div className="mt-4">
                {children ?? (
                    <pre className="max-h-[32rem] overflow-auto rounded-lg bg-muted/40 p-4 text-xs leading-relaxed break-words whitespace-pre-wrap">
                        {JSON.stringify(data, null, 2)}
                    </pre>
                )}
            </div>
        </details>
    );
}

export function RecordEmpty({
    title,
    description,
    createHref,
    createLabel,
}: {
    title: string;
    description: string;
    createHref?: string;
    createLabel?: string;
}) {
    return (
        <div className="py-12 text-center">
            <p className="font-medium">{title}</p>
            <p className="mx-auto mt-1 max-w-lg text-sm text-muted-foreground">
                {description}
            </p>
            {createHref && (
                <Link
                    className="button-primary mt-4 inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium"
                    href={createHref}
                >
                    {createLabel}
                </Link>
            )}
        </div>
    );
}

export function Amount({
    amount,
    currency,
}: {
    amount: string;
    currency: string;
}) {
    return (
        <span className="font-semibold">{formatMoney(amount, currency)}</span>
    );
}

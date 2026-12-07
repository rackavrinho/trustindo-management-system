import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Quotation = {
    id: number;
    quotation_uuid: string;
    title: string | null;
    customer: string | null;
    source_type?: string;
    source_calculation_uuid?: string;
    sensitive_details: boolean;
    status: string;
    currency: string;
    total_amount: string;
    created_at: string;
    released_at: string | null;
    released_by: string | null;
    customer_snapshot?: Record<string, unknown>;
    source_snapshot?: Record<string, unknown>;
    price_snapshot?: Record<string, unknown>;
};
type Props = {
    quotation: Quotation;
    canRelease: boolean;
    statusMessage: string | null;
};

export default function QuotationShow({
    quotation,
    canRelease,
    statusMessage,
}: Props) {
    const releaseForm = useForm({});
    const [releaseError, setReleaseError] = useState<string | null>(null);
    const isDraft = quotation.status === 'draft';

    function releaseQuotation() {
        setReleaseError(null);
        if (!window.confirm('Release quotation ini sekarang?')) return;

        releaseForm.post(`/sales/quotations/${quotation.id}/release`, {
            preserveScroll: true,
            onError: (errors) => {
                setReleaseError(
                    errors.quotation ??
                        'Quotation tidak dapat di-release. Muat ulang halaman dan periksa statusnya.',
                );
            },
        });
    }

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Quotation" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={quotation.title || 'Quotation'}
                    description={quotation.quotation_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/quotations">Daftar Quotation</Link>
                </Button>
            </div>
            {statusMessage && (
                <p
                    role="status"
                    className="rounded-lg border border-border bg-card p-3 text-sm"
                >
                    {statusMessage}
                </p>
            )}
            {releaseError && (
                <p
                    role="alert"
                    className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                >
                    {releaseError}
                </p>
            )}
            <section className="panel grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">
                        {quotation.customer ?? '—'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Quotation · {quotation.quotation_uuid}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Sumber kalkulasi
                    </p>
                    <p className="mt-1 font-semibold capitalize">
                        {quotation.source_type}
                    </p>
                    {quotation.sensitive_details && (
                        <p className="text-xs break-all text-muted-foreground">
                            {quotation.source_calculation_uuid}
                        </p>
                    )}
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <span className="mt-2 inline-block rounded-full border border-divider px-2.5 py-1 text-xs">
                        {quotation.status === 'released' ? 'Released' : 'Draft'}
                    </span>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {quotation.status === 'released'
                            ? 'Quotation telah di-release.'
                            : 'Quotation masih draft dan belum di-release.'}
                    </p>
                    {quotation.released_at && (
                        <p className="mt-1 text-xs text-muted-foreground">
                            Dirilis {formatDate(quotation.released_at)}
                            {quotation.released_by
                                ? ` oleh ${quotation.released_by}`
                                : ''}
                        </p>
                    )}
                    {canRelease && isDraft && (
                        <Button
                            className="mt-3"
                            size="sm"
                            onClick={releaseQuotation}
                            disabled={releaseForm.processing}
                        >
                            {releaseForm.processing
                                ? 'Memproses…'
                                : 'Release Quotation'}
                        </Button>
                    )}
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal dibuat
                    </p>
                    <p className="mt-1">{formatDate(quotation.created_at)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Total snapshot · {quotation.currency}
                    </p>
                    <p className="mt-1 text-xl font-bold">
                        {formatMoney(
                            quotation.total_amount,
                            quotation.currency,
                        )}
                    </p>
                </div>
            </section>
            {quotation.sensitive_details && (
                <>
                    <SnapshotPanel
                        title="Snapshot Customer"
                        data={quotation.customer_snapshot ?? {}}
                    />
                    <SnapshotPanel
                        title="Snapshot sumber kalkulasi"
                        data={quotation.source_snapshot ?? {}}
                    />
                    <SnapshotPanel
                        title="Snapshot harga (tanpa hitung ulang markup)"
                        data={quotation.price_snapshot ?? {}}
                    />
                </>
            )}
        </div>
    );
}

import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Quotation = {
    id: number;
    quotation_uuid: string;
    title: string | null;
    customer: string | null;
    source_type: string;
    source_calculation_uuid: string;
    status: string;
    currency: string;
    total_amount: string;
    created_at: string;
    customer_snapshot: Record<string, unknown>;
    source_snapshot: Record<string, unknown>;
    price_snapshot: Record<string, unknown>;
};
type Props = { quotation: Quotation };

export default function QuotationShow({ quotation }: Props) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Draft Quotation" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={quotation.title || 'Draft Quotation'}
                    description={quotation.quotation_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/quotations">Daftar Quotation</Link>
                </Button>
            </div>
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
                    <p className="text-xs break-all text-muted-foreground">
                        {quotation.source_calculation_uuid}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <span className="mt-2 inline-block rounded-full border border-divider px-2.5 py-1 text-xs">
                        Draft
                    </span>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Belum disetujui, diterbitkan, atau dikirim.
                    </p>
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
            <SnapshotPanel
                title="Snapshot Customer"
                data={quotation.customer_snapshot}
            />
            <SnapshotPanel
                title="Snapshot sumber kalkulasi"
                data={quotation.source_snapshot}
            />
            <SnapshotPanel
                title="Snapshot harga (tanpa hitung ulang markup)"
                data={quotation.price_snapshot}
            />
        </div>
    );
}

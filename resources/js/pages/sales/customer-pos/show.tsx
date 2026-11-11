import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel, StatusBadge } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';
type Quotation = {
    id: number;
    quotation_uuid: string;
    status: string;
    currency: string;
    total_amount: string;
    pivot: {
        amount_difference: string | null;
        quotation_snapshot: Record<string, unknown>;
    } | null;
};
type PO = {
    id: number;
    external_po_number: string;
    customer: string;
    customer_id: number;
    po_date: string;
    received_at: string;
    currency: string;
    order_amount: string;
    status: string;
    quotations: Quotation[];
    customer_snapshot: Record<string, unknown>;
    po_snapshot: Record<string, unknown>;
};
export default function CustomerPoShow({
    purchaseOrder: po,
}: {
    purchaseOrder: PO;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title={`PO ${po.external_po_number}`} />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={`PO ${po.external_po_number}`}
                    description="Pencatatan PO eksternal Customer."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/customer-pos">Daftar PO</Link>
                </Button>
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">{po.customer}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal PO / diterima
                    </p>
                    <p className="mt-1">
                        {formatDate(po.po_date)} / {formatDate(po.received_at)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Nominal PO · {po.currency}
                    </p>
                    <p className="mt-1 font-semibold">
                        {formatMoney(po.order_amount, po.currency)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                        <StatusBadge status={po.status} />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Status pencatatan, bukan verifikasi PO.
                    </p>
                </div>
            </section>
            <section className="panel p-5">
                <h2 className="mb-3 font-semibold">Referensi Quotation</h2>
                {po.quotations.length ? (
                    <ul className="space-y-3">
                        {po.quotations.map((q) => (
                            <li
                                key={q.id}
                                className="rounded-lg border border-divider p-4 text-sm"
                            >
                                <Link
                                    className="font-semibold text-primary hover:underline"
                                    href={`/sales/quotations/${q.id}`}
                                >
                                    {q.quotation_uuid}
                                </Link>
                                <p className="mt-1">
                                    Status quotation: {q.status} ·{' '}
                                    {formatMoney(q.total_amount, q.currency)}
                                </p>
                                {q.pivot?.amount_difference !== null &&
                                    q.pivot?.amount_difference !==
                                        undefined && (
                                        <p className="mt-1 text-muted-foreground">
                                            Selisih referensi PO−Quotation:{' '}
                                            {formatMoney(
                                                q.pivot.amount_difference,
                                                q.currency,
                                            )}
                                        </p>
                                    )}
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Referensi tidak membuktikan Quotation telah
                                    dikirim.
                                </p>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Tidak ada referensi Quotation.
                    </p>
                )}
            </section>
            <SnapshotPanel
                title="Snapshot Customer"
                data={po.customer_snapshot}
            />
            <SnapshotPanel title="Snapshot PO" data={po.po_snapshot} />
        </div>
    );
}

import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel, StatusBadge } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';
type PurchaseOrder = {
    id: number;
    external_po_number: string;
    snapshot: Record<string, unknown> | null;
};
type Invoice = {
    id: number;
    invoice_uuid: string;
    draft_date: string;
    customer: string | null;
    customer_id: number;
    currency: string;
    total_amount: string;
    status: string;
    customer_snapshot: Record<string, unknown>;
    billing_snapshot: Record<string, unknown>;
    invoice_snapshot: Record<string, unknown>;
    purchase_orders: PurchaseOrder[];
    operational_reconciliations: { reconciliation_uuid: string }[];
    created_at: string;
};
export default function CustomerInvoiceShow({
    invoice,
    printPreviewContext,
    printPreviewNotice,
}: {
    invoice: Invoice;
    printPreviewContext: 'trading' | 'trucking' | null;
    printPreviewNotice: string | null;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Draft Invoice" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Draft Invoice"
                    description={invoice.invoice_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/customer-invoices">Daftar Invoice</Link>
                </Button>
                {printPreviewContext && (
                    <Button asChild variant="outline">
                        <Link
                            href={`/sales/customer-invoices/${invoice.id}/${printPreviewContext === 'trucking' ? 'trucking-print-preview' : 'print-preview'}`}
                        >
                            Print Preview
                        </Link>
                    </Button>
                )}
            </div>
            {printPreviewNotice && (
                <p className="text-sm text-amber-700" role="status">
                    {printPreviewNotice}
                </p>
            )}
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">
                        {invoice.customer ?? '—'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal draft
                    </p>
                    <p className="mt-1">{formatDate(invoice.draft_date)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                        <StatusBadge status={invoice.status} />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Belum diterbitkan atau dikirim.
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Nominal referensi
                    </p>
                    <p className="mt-1 text-lg font-bold">
                        {formatMoney(invoice.total_amount, invoice.currency)}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {invoice.currency} · dari nominal PO
                    </p>
                </div>
            </section>
            {!!invoice.operational_reconciliations.length && (
                <section className="panel p-5">
                    <h2 className="mb-3 font-semibold">
                        Referensi Rekonsil Operational
                    </h2>
                    <ul className="list-disc space-y-1 pl-5 text-sm">
                        {invoice.operational_reconciliations.map((item) => (
                            <li key={item.reconciliation_uuid}>
                                {item.reconciliation_uuid}
                            </li>
                        ))}
                    </ul>
                    <p className="mt-3 text-xs text-muted-foreground">
                        Referensi tidak membuktikan approval, penerbitan, atau
                        pembayaran.
                    </p>
                </section>
            )}
            <section className="panel p-5">
                <h2 className="mb-3 font-semibold">PO sumber</h2>
                <ul className="space-y-3">
                    {invoice.purchase_orders.map((po) => (
                        <li
                            key={po.id}
                            className="rounded-lg border border-divider p-4"
                        >
                            <Link
                                className="font-semibold text-primary hover:underline"
                                href={`/sales/customer-pos/${po.id}`}
                            >
                                {po.external_po_number}
                            </Link>
                            {po.snapshot && (
                                <SnapshotPanel
                                    title="Snapshot PO"
                                    data={po.snapshot}
                                />
                            )}
                        </li>
                    ))}
                </ul>
                <p className="mt-3 text-xs text-muted-foreground">
                    Nominal referensi tidak membuktikan kelayakan penagihan.
                </p>
            </section>
            <SnapshotPanel
                title="Snapshot Customer"
                data={invoice.customer_snapshot}
            />
            <SnapshotPanel
                title="Informasi penagihan"
                data={invoice.billing_snapshot}
            />
            <SnapshotPanel
                title="Snapshot Invoice"
                data={invoice.invoice_snapshot}
            />
        </div>
    );
}

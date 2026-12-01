import { Head, Link, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Item = {
    id: number;
    description: string;
    quantity: string;
    unit: string;
    unit_price: string;
    line_total: string;
};
type CustomerPurchaseOrder = {
    id: number;
    external_po_number: string;
    po_date: string;
    customer_name: string;
};
type PurchaseOrder = {
    id: number;
    purchase_order_uuid: string;
    supplier_name: string;
    vendor_quotation_reference: string | null;
    draft_date: string;
    currency: string;
    notes: string | null;
    total_amount: string;
    creator: string;
    department: string;
    status: string;
    released_at: string | null;
    released_by: string | null;
    created_at: string;
    items: Item[];
    customer_purchase_orders: CustomerPurchaseOrder[];
};
function formatDateTime(value: string | null): string {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('id-ID', {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(date);
}
export default function VendorPurchaseOrderShow({
    purchaseOrder,
    canRelease,
    statusMessage,
}: {
    purchaseOrder: PurchaseOrder;
    canRelease: boolean;
    statusMessage: string | null;
}) {
    const releaseForm = useForm({});
    const release = () => {
        if (
            !window.confirm(
                'Release Vendor Purchase Order ini? PO yang dirilis dapat digunakan untuk mencatat Goods Receipt.',
            )
        ) {
            return;
        }

        releaseForm.post(
            `/purchasing/vendor-purchase-orders/${purchaseOrder.id}/release`,
            {
                preserveScroll: true,
            },
        );
    };

    return (
        <div className="space-y-6">
            <Head title="Detail Vendor Purchase Order" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Vendor Purchase Order"
                    description={
                        purchaseOrder.status === 'released'
                            ? 'Vendor Purchase Order telah dirilis untuk pencatatan Goods Receipt.'
                            : 'Draft internal, belum diterbitkan dan belum dapat digunakan untuk Goods Receipt.'
                    }
                />
                <div className="flex flex-wrap gap-2">
                    {canRelease && purchaseOrder.status === 'draft' && (
                        <Button
                            onClick={release}
                            disabled={releaseForm.processing}
                        >
                            {releaseForm.processing
                                ? 'Releasing…'
                                : 'Release PO'}
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href="/purchasing/vendor-purchase-orders">
                            Kembali
                        </Link>
                    </Button>
                </div>
            </div>
            {statusMessage && (
                <p
                    className="rounded-lg border border-primary/30 bg-primary/5 p-3 text-sm"
                    role="status"
                >
                    {statusMessage}
                </p>
            )}
            {Object.keys(releaseForm.errors).length > 0 && (
                <div
                    className="rounded-lg border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
                    role="alert"
                >
                    {Object.values(releaseForm.errors).join(' ')}
                </div>
            )}
            <section className="panel divide-y divide-divider">
                {[
                    ['ID draft', purchaseOrder.purchase_order_uuid],
                    ['Supplier', purchaseOrder.supplier_name],
                    [
                        'Referensi Quotation Vendor',
                        purchaseOrder.vendor_quotation_reference,
                    ],
                    ['Tanggal draft', formatDate(purchaseOrder.draft_date)],
                    ['Mata uang', purchaseOrder.currency],
                    [
                        'Status',
                        purchaseOrder.status === 'released'
                            ? 'Released'
                            : 'Draft · belum diterbitkan',
                    ],
                    ...(purchaseOrder.status === 'released'
                        ? [
                              ['Released oleh', purchaseOrder.released_by],
                              [
                                  'Waktu release',
                                  formatDateTime(purchaseOrder.released_at),
                              ],
                          ]
                        : []),
                    ['Pembuat', purchaseOrder.creator],
                    ['Departemen', purchaseOrder.department],
                    ['Catatan', purchaseOrder.notes],
                    [
                        'Total PO',
                        formatMoney(
                            purchaseOrder.total_amount,
                            purchaseOrder.currency,
                        ),
                    ],
                    [
                        'Tanggal pencatatan',
                        formatDate(purchaseOrder.created_at),
                    ],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="grid gap-1 p-4 sm:grid-cols-[220px_1fr] sm:gap-4"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value || '—'}</dd>
                    </div>
                ))}
            </section>
            {purchaseOrder.customer_purchase_orders.length > 0 && (
                <section className="panel space-y-3 p-5">
                    <h2 className="font-semibold">
                        Referensi Customer PO Trading
                    </h2>
                    <ul className="space-y-2 text-sm">
                        {purchaseOrder.customer_purchase_orders.map(
                            (customerPo) => (
                                <li
                                    key={customerPo.id}
                                    className="rounded-lg border border-divider p-3"
                                >
                                    {customerPo.external_po_number} ·{' '}
                                    {customerPo.customer_name} ·{' '}
                                    {customerPo.po_date}
                                </li>
                            ),
                        )}
                    </ul>
                </section>
            )}
            <section className="panel p-4 sm:p-5">
                <h2 className="mb-4 font-semibold">Rincian item</h2>
                <div
                    className="overflow-x-auto"
                    role="region"
                    aria-label="Rincian item Purchase Order"
                    tabIndex={0}
                >
                    <table className="w-full min-w-[700px] text-left text-sm">
                        <thead>
                            <tr className="text-muted-foreground">
                                <th className="p-3">Deskripsi</th>
                                <th className="p-3">Kuantitas</th>
                                <th className="p-3">Satuan</th>
                                <th className="p-3">Harga satuan</th>
                                <th className="p-3">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            {purchaseOrder.items.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-t border-divider"
                                >
                                    <td className="p-3">{item.description}</td>
                                    <td className="p-3">{item.quantity}</td>
                                    <td className="p-3">{item.unit}</td>
                                    <td className="p-3">
                                        {formatMoney(
                                            item.unit_price,
                                            purchaseOrder.currency,
                                        )}
                                    </td>
                                    <td className="p-3 font-semibold">
                                        {formatMoney(
                                            item.line_total,
                                            purchaseOrder.currency,
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <p className="mt-3 text-right text-sm font-semibold">
                    Total PO:{' '}
                    {formatMoney(
                        purchaseOrder.total_amount,
                        purchaseOrder.currency,
                    )}
                </p>
            </section>
        </div>
    );
}

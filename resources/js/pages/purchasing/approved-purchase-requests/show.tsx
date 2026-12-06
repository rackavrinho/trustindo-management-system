import { Head, Link } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Item = {
    id: number;
    description: string;
    quantity: string;
    unit: string;
    estimated_unit_price: string;
    estimated_total: string;
};
type CustomerPurchaseOrder = {
    external_po_number: string;
    po_date: string;
    customer_name: string;
};
type ApprovedPurchaseRequest = {
    id: number;
    request_uuid: string;
    requester_name: string;
    department_name: string;
    department_code: string;
    description: string;
    total_estimated: string;
    status: 'approved';
    submitted_at: string;
    approved_at: string;
    approved_by: string | null;
    items: Item[];
    customer_purchase_orders: CustomerPurchaseOrder[];
};

function formatEstimate(value: string): string {
    const number = Number(value);
    return Number.isFinite(number)
        ? new Intl.NumberFormat('id-ID', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }).format(number)
        : value;
}

export default function ApprovedPurchaseRequestShow({
    purchaseRequest,
}: {
    purchaseRequest: ApprovedPurchaseRequest;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title={`Detail ${purchaseRequest.request_uuid}`} />
            <div className="flex flex-wrap items-start justify-between gap-3">
                <PageTitle
                    title="Detail Purchase Request Disetujui"
                    description="Tampilan read-only Purchase Request dan metadata persetujuannya."
                />
                <Link
                    className="button-secondary inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium"
                    href="/purchasing/approved-purchase-requests"
                >
                    Kembali
                </Link>
            </div>
            <section className="panel divide-y divide-divider">
                {[
                    ['Nomor Purchase Request', purchaseRequest.request_uuid],
                    [
                        'Tanggal pengajuan',
                        formatDate(purchaseRequest.submitted_at),
                    ],
                    [
                        'Department',
                        `${purchaseRequest.department_name} (${purchaseRequest.department_code})`,
                    ],
                    ['Pemohon', purchaseRequest.requester_name],
                    ['Ringkasan pengadaan', purchaseRequest.description],
                    ['Status', 'Disetujui'],
                    [
                        'Tanggal persetujuan',
                        formatDate(purchaseRequest.approved_at),
                    ],
                    ['Disetujui oleh', purchaseRequest.approved_by ?? '—'],
                    [
                        'Total estimasi',
                        formatEstimate(purchaseRequest.total_estimated),
                    ],
                ].map(([label, value]) => (
                    <div
                        key={label}
                        className="grid gap-1 p-4 sm:grid-cols-[220px_1fr] sm:gap-4"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="min-w-0 text-sm font-medium whitespace-pre-wrap">
                            {value}
                        </dd>
                    </div>
                ))}
            </section>
            <section className="panel p-4 sm:p-5">
                <h2 className="mb-3 font-semibold">Rincian item</h2>
                {purchaseRequest.items.length ? (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[650px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Item</th>
                                    <th className="p-3">Kuantitas</th>
                                    <th className="p-3">Estimasi satuan</th>
                                    <th className="p-3">Estimasi total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseRequest.items.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {item.description}
                                        </td>
                                        <td className="p-3">
                                            {item.quantity} {item.unit}
                                        </td>
                                        <td className="p-3">
                                            {formatEstimate(
                                                item.estimated_unit_price,
                                            )}
                                        </td>
                                        <td className="p-3 font-medium">
                                            {formatEstimate(
                                                item.estimated_total,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Tidak ada rincian item.
                    </p>
                )}
            </section>
            {purchaseRequest.customer_purchase_orders.length > 0 && (
                <section className="panel p-4 sm:p-5">
                    <h2 className="mb-3 font-semibold">
                        Referensi Customer PO
                    </h2>
                    <ul className="space-y-2 text-sm">
                        {purchaseRequest.customer_purchase_orders.map((po) => (
                            <li
                                key={po.external_po_number}
                                className="rounded-md border border-divider p-3"
                            >
                                <span className="font-medium">
                                    {po.external_po_number}
                                </span>
                                <span className="text-muted-foreground">
                                    {' '}
                                    · {po.customer_name} ·{' '}
                                    {formatDate(po.po_date)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </div>
    );
}

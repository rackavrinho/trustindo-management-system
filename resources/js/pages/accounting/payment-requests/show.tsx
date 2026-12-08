import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { StatusBadge } from '@/components/sales-records';
import { formatDate } from '@/lib/sales-format';

type PaymentRequest = {
    id: number;
    request_uuid: string;
    requester_name_snapshot: string;
    department_name_snapshot: string;
    department_code_snapshot: string;
    payment_purpose: string;
    recipient: string;
    amount: string;
    currency: string;
    requested_at: string;
    notes: string | null;
    status: string;
    purchase_requests?: {
        id: number;
        request_uuid: string;
        department: string;
        total_estimated: string;
        status: string;
        url: string;
    }[];
    vendor_invoices?: {
        id: number;
        invoice_uuid: string;
        vendor_name: string;
        vendor_invoice_number: string;
        amount: string;
        currency: string;
        status: string;
        url?: string;
    }[];
};
function formatAmount(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function PaymentRequestShow({
    paymentRequest: request,
}: {
    paymentRequest: PaymentRequest;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Payment Request" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Payment Request"
                    description={request.request_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/payment-requests">
                        Daftar Payment Request
                    </Link>
                </Button>
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">Pemohon</p>
                    <p className="mt-1 font-semibold">
                        {request.requester_name_snapshot}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Departemen saat dibuat
                    </p>
                    <p className="mt-1">
                        {request.department_name_snapshot} (
                        {request.department_code_snapshot})
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal permintaan
                    </p>
                    <p className="mt-1">{formatDate(request.requested_at)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                        <StatusBadge status={request.status} />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Draft belum disetujui atau dibayar.
                    </p>
                </div>
            </section>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2">
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tujuan pembayaran
                    </p>
                    <p className="mt-1 whitespace-pre-wrap">
                        {request.payment_purpose}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Penerima</p>
                    <p className="mt-1">{request.recipient}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Nominal</p>
                    <p className="mt-1 text-lg font-bold">
                        {request.currency} {formatAmount(request.amount)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Catatan</p>
                    <p className="mt-1 whitespace-pre-wrap">
                        {request.notes || '—'}
                    </p>
                </div>
            </section>
            <section className="panel space-y-3 p-5">
                <h2 className="font-semibold">Referensi Purchase Request</h2>
                {request.purchase_requests?.length ? (
                    request.purchase_requests.map((purchaseRequest) => (
                        <div
                            key={purchaseRequest.id}
                            className="border-t border-divider pt-3 text-sm"
                        >
                            <Link
                                className="text-primary underline-offset-4 hover:underline"
                                href={purchaseRequest.url}
                            >
                                {purchaseRequest.request_uuid}
                            </Link>
                            <p className="text-muted-foreground">
                                {purchaseRequest.department} ·{' '}
                                {purchaseRequest.status} · estimasi{' '}
                                {purchaseRequest.total_estimated}
                            </p>
                        </div>
                    ))
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Tidak ada referensi Purchase Request yang dapat
                        ditampilkan dalam scope akses Anda.
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Referensi tidak menunjukkan persetujuan atau alokasi
                    nominal.
                </p>
            </section>
            <section className="panel space-y-3 p-5">
                <h2 className="font-semibold">Referensi Invoice Vendor</h2>
                {request.vendor_invoices?.length ? (
                    request.vendor_invoices.map((invoice) => (
                        <div
                            key={invoice.id}
                            className="border-t border-divider pt-3 text-sm"
                        >
                            {invoice.url ? (
                                <Link
                                    className="text-primary underline-offset-4 hover:underline"
                                    href={invoice.url}
                                >
                                    {invoice.vendor_name} ·{' '}
                                    {invoice.vendor_invoice_number}
                                </Link>
                            ) : (
                                <p>
                                    {invoice.vendor_name} ·{' '}
                                    {invoice.vendor_invoice_number}
                                </p>
                            )}
                            <p className="text-muted-foreground">
                                {invoice.invoice_uuid} · {invoice.status}
                            </p>
                        </div>
                    ))
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Tidak ada referensi Invoice Vendor.
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Payment Request tetap draft; tidak ada pembayaran atau
                    perubahan status invoice.
                </p>
            </section>
        </div>
    );
}

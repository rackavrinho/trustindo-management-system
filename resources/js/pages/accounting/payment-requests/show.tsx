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
        </div>
    );
}

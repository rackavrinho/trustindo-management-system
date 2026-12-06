import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageTitle } from '@/components/workspace';
import { StatusBadge } from '@/components/sales-records';

type Item = {
    id: number;
    description: string;
    quantity: string;
    unit: string;
    estimated_unit_price: string;
    estimated_total: string;
};
type CustomerPurchaseOrder = {
    id: number;
    external_po_number: string;
    po_date: string;
    customer_name: string;
};
type PurchaseRequest = {
    id: number;
    request_uuid: string;
    requester: string;
    requester_name_snapshot: string;
    department: string;
    department_code: string;
    department_name_snapshot: string;
    description: string;
    items: Item[];
    total_estimated: string;
    status: string;
    created_at: string;
    submitted_at: string | null;
    submitted_by: string | null;
    approved_at: string | null;
    approved_by: string | null;
    rejected_at: string | null;
    rejected_by: string | null;
    rejection_reason: string | null;
    customer_purchase_orders: CustomerPurchaseOrder[];
    payment_requests?: {
        id: number;
        request_uuid: string;
        payment_purpose: string;
        amount: string;
        currency: string;
        status: string;
        url: string;
    }[];
};
function formatEstimate(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function PurchaseRequestShow({
    purchaseRequest: request,
    reviewMode = false,
    canSubmit = false,
    canApprove = false,
    canReject = false,
}: {
    purchaseRequest: PurchaseRequest;
    reviewMode?: boolean;
    canSubmit?: boolean;
    canApprove?: boolean;
    canReject?: boolean;
}) {
    const [approveOpen, setApproveOpen] = useState(false);
    const [rejectOpen, setRejectOpen] = useState(false);
    const rejection = useForm({ reason: '' });
    const baseUrl = `/accounting/purchase-requests/${request.id}`;

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Purchase Request" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Purchase Request"
                    description={request.request_uuid}
                />
                <div className="flex flex-wrap gap-2">
                    {canSubmit && (
                        <Button
                            onClick={() =>
                                router.post(
                                    `${baseUrl}/submit`,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Ajukan Persetujuan
                        </Button>
                    )}
                    {canApprove && (
                        <Button onClick={() => setApproveOpen(true)}>
                            Setujui Pengajuan
                        </Button>
                    )}
                    {canReject && (
                        <Button
                            variant="outline"
                            onClick={() => setRejectOpen(true)}
                        >
                            Tolak Pengajuan
                        </Button>
                    )}
                    <Button asChild variant="outline">
                        <Link
                            href={
                                reviewMode
                                    ? '/accounting/purchase-requests/review'
                                    : '/accounting/purchase-requests'
                            }
                        >
                            {reviewMode
                                ? 'Kembali ke antrean'
                                : 'Daftar Purchase Request'}
                        </Link>
                    </Button>
                </div>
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
                        {request.department_code})
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                        <StatusBadge status={request.status} />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        {request.status === 'draft'
                            ? 'Draft belum diajukan.'
                            : request.status === 'submitted'
                              ? 'Menunggu keputusan approver Accounting.'
                              : request.status === 'approved'
                                ? 'Persetujuan Purchase Request tidak berarti persetujuan pembayaran.'
                                : 'Pengajuan ditolak.'}
                    </p>
                    {request.status === 'draft' &&
                        request.department_code !== 'ACC' && (
                            <p className="mt-2 text-xs text-muted-foreground">
                                Pengajuan hanya tersedia untuk Purchase Request
                                pada Department Accounting (ACC), sesuai cakupan
                                approver.
                            </p>
                        )}
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Total estimasi
                    </p>
                    <p className="mt-1 text-lg font-bold">
                        {formatEstimate(request.total_estimated)}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Mata uang belum ditetapkan.
                    </p>
                </div>
            </section>
            {(request.submitted_at ||
                request.approved_at ||
                request.rejected_at) && (
                <section className="panel space-y-3 p-5">
                    <h2 className="font-semibold">
                        Riwayat pengajuan dan keputusan
                    </h2>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="text-muted-foreground">Diajukan</dt>
                            <dd>
                                {request.submitted_by ?? '—'} ·{' '}
                                {request.submitted_at ?? '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Disetujui</dt>
                            <dd>
                                {request.approved_by ?? '—'} ·{' '}
                                {request.approved_at ?? '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">Ditolak</dt>
                            <dd>
                                {request.rejected_by ?? '—'} ·{' '}
                                {request.rejected_at ?? '—'}
                            </dd>
                        </div>
                        {request.rejection_reason && (
                            <div>
                                <dt className="text-muted-foreground">
                                    Alasan penolakan
                                </dt>
                                <dd className="whitespace-pre-wrap">
                                    {request.rejection_reason}
                                </dd>
                            </div>
                        )}
                    </dl>
                </section>
            )}
            {request.customer_purchase_orders.length > 0 && (
                <section className="panel space-y-3 p-5">
                    <h2 className="font-semibold">
                        Referensi Customer PO Trading
                    </h2>
                    <ul className="space-y-2 text-sm">
                        {request.customer_purchase_orders.map(
                            (purchaseOrder) => (
                                <li
                                    key={purchaseOrder.id}
                                    className="rounded-lg border border-divider p-3"
                                >
                                    {purchaseOrder.external_po_number} ·{' '}
                                    {purchaseOrder.customer_name} ·{' '}
                                    {purchaseOrder.po_date}
                                </li>
                            ),
                        )}
                    </ul>
                </section>
            )}
            {request.payment_requests &&
                request.payment_requests.length > 0 && (
                    <section className="panel space-y-3 p-5">
                        <h2 className="font-semibold">
                            Referensi Payment Request
                        </h2>
                        <ul className="space-y-2 text-sm">
                            {request.payment_requests.map((paymentRequest) => (
                                <li key={paymentRequest.id}>
                                    <Link
                                        className="text-primary underline-offset-4 hover:underline"
                                        href={paymentRequest.url}
                                    >
                                        {paymentRequest.request_uuid}
                                    </Link>
                                    {' · '}
                                    {paymentRequest.payment_purpose}
                                    {' · '}
                                    {paymentRequest.currency}{' '}
                                    {formatEstimate(paymentRequest.amount)}
                                    {' · '}
                                    {paymentRequest.status}
                                </li>
                            ))}
                        </ul>
                        <p className="text-xs text-muted-foreground">
                            Referensi ini tidak membuktikan persetujuan atau
                            pembayaran.
                        </p>
                    </section>
                )}
            <section className="panel space-y-4 p-5">
                <div>
                    <h2 className="font-semibold">Deskripsi kebutuhan</h2>
                    <p className="mt-2 text-sm whitespace-pre-wrap">
                        {request.description}
                    </p>
                </div>
                <div>
                    <h2 className="mb-3 font-semibold">Rincian item</h2>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[680px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Item</th>
                                    <th className="p-3">Kuantitas</th>
                                    <th className="p-3">Satuan</th>
                                    <th className="p-3">
                                        Estimasi harga satuan
                                    </th>
                                    <th className="p-3">Estimasi total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {request.items.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {item.description}
                                        </td>
                                        <td className="p-3">{item.quantity}</td>
                                        <td className="p-3">{item.unit}</td>
                                        <td className="p-3">
                                            {formatEstimate(
                                                item.estimated_unit_price,
                                            )}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatEstimate(
                                                item.estimated_total,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr className="border-t border-divider font-bold">
                                    <td colSpan={4} className="p-3 text-right">
                                        Total estimasi
                                    </td>
                                    <td className="p-3">
                                        {formatEstimate(
                                            request.total_estimated,
                                        )}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </section>
            <Dialog open={approveOpen} onOpenChange={setApproveOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Setujui Purchase Request?</DialogTitle>
                        <DialogDescription>
                            Keputusan ini mengubah status menjadi Disetujui dan
                            dicatat pada audit trail. Ini bukan persetujuan
                            pembayaran.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setApproveOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            onClick={() =>
                                router.post(
                                    `${baseUrl}/approve`,
                                    {},
                                    { onSuccess: () => setApproveOpen(false) },
                                )
                            }
                        >
                            Konfirmasi Persetujuan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={rejectOpen} onOpenChange={setRejectOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Tolak Purchase Request</DialogTitle>
                        <DialogDescription>
                            Alasan wajib disimpan pada Purchase Request dan
                            tidak disalin ke audit log umum.
                        </DialogDescription>
                    </DialogHeader>
                    <label className="grid gap-2 text-sm font-medium">
                        Alasan penolakan
                        <textarea
                            className="field min-h-28"
                            required
                            minLength={3}
                            maxLength={2000}
                            value={rejection.data.reason}
                            onChange={(event) =>
                                rejection.setData('reason', event.target.value)
                            }
                            aria-invalid={Boolean(rejection.errors.reason)}
                        />
                        {rejection.errors.reason && (
                            <span className="text-destructive">
                                {rejection.errors.reason}
                            </span>
                        )}
                    </label>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setRejectOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            disabled={
                                rejection.processing ||
                                rejection.data.reason.trim().length < 3
                            }
                            onClick={() =>
                                rejection.post(`${baseUrl}/reject`, {
                                    onSuccess: () => {
                                        setRejectOpen(false);
                                        rejection.reset();
                                    },
                                })
                            }
                        >
                            Konfirmasi Penolakan
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

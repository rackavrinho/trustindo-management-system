import { Head } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type PurchaseRequest = {
    id: number;
    request_uuid: string;
    requester_name_snapshot: string;
    department_name_snapshot: string;
    department_code_snapshot: string;
    description: string;
    total_estimated: string;
    items_count: number;
    created_at: string;
};

export default function ApprovedPurchaseRequests({
    purchaseRequests,
    approvalWorkflowAvailable,
}: {
    purchaseRequests: Paginated<PurchaseRequest>;
    approvalWorkflowAvailable: boolean;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Purchase Request Disetujui" />
            <PageTitle
                title="Purchase Request Disetujui"
                description="Purchase Request yang sudah memiliki persetujuan sah akan ditampilkan di sini."
            />
            <section className="panel p-4 sm:p-5">
                {purchaseRequests.data.length > 0 ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Purchase Request Disetujui"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[850px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Nomor Permintaan</th>
                                    <th className="p-3">Pemohon</th>
                                    <th className="p-3">Departemen</th>
                                    <th className="p-3">Ringkasan</th>
                                    <th className="p-3">Item</th>
                                    <th className="p-3">Estimasi</th>
                                    <th className="p-3">Tanggal</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseRequests.data.map((request) => (
                                    <tr
                                        key={request.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3 font-mono text-xs">
                                            {request.request_uuid}
                                        </td>
                                        <td className="p-3">
                                            {request.requester_name_snapshot}
                                        </td>
                                        <td className="p-3">
                                            {request.department_name_snapshot}
                                        </td>
                                        <td className="max-w-sm p-3">
                                            {request.description}
                                        </td>
                                        <td className="p-3">
                                            {request.items_count}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                request.total_estimated,
                                                'IDR',
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(request.created_at)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="py-12 text-center" role="status">
                        <ClipboardList
                            aria-hidden="true"
                            className="mx-auto mb-3 size-8 text-muted-foreground"
                        />
                        <p className="font-medium">
                            {approvalWorkflowAvailable
                                ? 'Belum ada Purchase Request yang disetujui'
                                : 'Workflow persetujuan belum tersedia'}
                        </p>
                        <p className="mx-auto mt-1 max-w-xl text-sm text-muted-foreground">
                            {approvalWorkflowAvailable
                                ? 'Tidak ada Purchase Request dengan status approved dan bukti persetujuan yang valid.'
                                : 'Purchase Request Accounting saat ini hanya berstatus draft. Draft tidak ditampilkan sebagai Purchase Request Disetujui.'}
                        </p>
                    </div>
                )}
                <Pagination page={purchaseRequests} />
            </section>
        </div>
    );
}

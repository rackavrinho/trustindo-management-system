import { Head, router } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { StatusBadge } from '@/components/sales-records';
import { TableRowAction } from '@/components/table-row-action';

type PurchaseRequest = {
    id: number;
    request_uuid: string;
    requester: string;
    department: string;
    description: string;
    total_estimated: string;
    submitted_at: string;
};

export default function PurchaseRequestReviewIndex({
    purchaseRequests,
    filters,
}: {
    purchaseRequests: Paginated<PurchaseRequest>;
    filters: { search: string };
}) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/purchase-requests/review',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Review Purchase Request" />
            <PageTitle
                title="Review Purchase Request"
                description="Pengajuan Accounting dalam Department aktif yang menunggu keputusan Anda."
            />
            <section className="panel space-y-4 p-5">
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-2 sm:flex-row"
                >
                    <input
                        className="field min-w-0 flex-1"
                        aria-label="Cari pengajuan"
                        placeholder="Cari UUID atau uraian..."
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <Button type="submit" variant="outline">
                        Cari
                    </Button>
                </form>
                {purchaseRequests.data.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Nomor</th>
                                    <th className="p-3">Pemohon</th>
                                    <th className="p-3">Department</th>
                                    <th className="p-3">Uraian</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseRequests.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {row.request_uuid.slice(0, 12)}…
                                        </td>
                                        <td className="p-3">{row.requester}</td>
                                        <td className="p-3">
                                            {row.department}
                                        </td>
                                        <td className="max-w-sm truncate p-3">
                                            {row.description}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status="submitted" />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/accounting/purchase-requests/review/${row.id}`}
                                                    label="Tinjau Purchase Request"
                                                    icon={Eye}
                                                />
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <div className="rounded-xl border border-divider px-4 py-12 text-center">
                        <h2 className="font-semibold">
                            Tidak ada pengajuan menunggu
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Pengajuan pada Department Accounting Anda akan
                            tampil di sini.
                        </p>
                    </div>
                )}
                <Pagination page={purchaseRequests} />
            </section>
        </div>
    );
}

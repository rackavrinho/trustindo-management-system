import { Head, router } from '@inertiajs/react';
import { ClipboardList, Eye } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { TableRowAction } from '@/components/table-row-action';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type PurchaseRequest = {
    id: number;
    request_uuid: string;
    requester_name_snapshot: string;
    department_name_snapshot: string;
    description: string;
    total_estimated: string;
    items_count: number;
    submitted_at: string;
    approved_at: string;
    status: 'approved';
};
type Props = {
    purchaseRequests: Paginated<PurchaseRequest>;
    filters: { search: string; department: string };
    departments: string[];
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

export default function ApprovedPurchaseRequests({
    purchaseRequests,
    filters,
    departments,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [department, setDepartment] = useState(filters.department);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/approved-purchase-requests',
            {
                search: search || undefined,
                department: department || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setDepartment('');
        router.get(
            '/purchasing/approved-purchase-requests',
            {},
            {
                preserveState: false,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Purchase Request Disetujui" />
            <PageTitle
                title="Purchase Request Disetujui"
                description="Purchase Request berstatus disetujui yang tersedia untuk referensi Purchasing."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Purchase Request Disetujui"
                        description="Cari berdasarkan nomor, pemohon, department, atau uraian."
                        onApply={submit}
                        onReset={reset}
                    >
                        <label className="block">
                            <span className="label">Pencarian</span>
                            <input
                                className="field w-full"
                                aria-label="Cari Purchase Request disetujui"
                                placeholder="Nomor, pemohon, atau uraian..."
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </label>
                        <label className="block">
                            <span className="label">Department</span>
                            <select
                                className="field w-full"
                                value={department}
                                onChange={(event) =>
                                    setDepartment(event.target.value)
                                }
                            >
                                <option value="">Semua Department</option>
                                {departments.map((value) => (
                                    <option key={value} value={value}>
                                        {value}
                                    </option>
                                ))}
                            </select>
                        </label>
                    </FilterSheet>
                </div>
                {purchaseRequests.data.length > 0 ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Purchase Request Disetujui"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[1050px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">
                                        Nomor Purchase Request
                                    </th>
                                    <th className="p-3">Tanggal pengajuan</th>
                                    <th className="p-3">Department</th>
                                    <th className="p-3">Pemohon</th>
                                    <th className="p-3">Ringkasan pengadaan</th>
                                    <th className="p-3">Item</th>
                                    <th className="p-3">Estimasi</th>
                                    <th className="p-3">Tanggal persetujuan</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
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
                                            {formatDate(request.submitted_at)}
                                        </td>
                                        <td className="p-3">
                                            {request.department_name_snapshot}
                                        </td>
                                        <td className="p-3">
                                            {request.requester_name_snapshot}
                                        </td>
                                        <td className="max-w-sm p-3">
                                            {request.description}
                                        </td>
                                        <td className="p-3">
                                            {request.items_count}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatEstimate(
                                                request.total_estimated,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(request.approved_at)}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Disetujui
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/purchasing/approved-purchase-requests/${request.id}`}
                                                    label="Lihat Purchase Request disetujui"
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
                    <div className="py-12 text-center" role="status">
                        <ClipboardList
                            aria-hidden="true"
                            className="mx-auto mb-3 size-8 text-muted-foreground"
                        />
                        <p className="font-medium">
                            Belum ada Purchase Request yang disetujui
                        </p>
                        <p className="mx-auto mt-1 max-w-xl text-sm text-muted-foreground">
                            Hanya Purchase Request dengan status dan metadata
                            persetujuan yang valid ditampilkan di sini.
                        </p>
                    </div>
                )}
                <Pagination page={purchaseRequests} />
            </section>
        </div>
    );
}

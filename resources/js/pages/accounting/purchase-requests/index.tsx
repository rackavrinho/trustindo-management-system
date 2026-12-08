import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type PurchaseRequest = {
    id: number;
    request_uuid: string;
    requester: string;
    department: string;
    department_code: string;
    description: string;
    item_count: number;
    total_estimated: string;
    status: string;
    created_at: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    purchaseRequests: Paginated<PurchaseRequest>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canReview: boolean;
    canManageDeleted: boolean;
};
function formatEstimate(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function PurchaseRequestsIndex({
    purchaseRequests,
    filters,
    canCreate,
    canReview,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/purchase-requests',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Purchase Request" />
            <PageTitle
                title="Purchase Request"
                description="Draft kebutuhan pengadaan milik Anda. Estimasi dihitung server; mata uang belum ditetapkan."
            />
            {canReview && (
                <div className="flex justify-end">
                    <Button asChild variant="outline">
                        <Link href="/accounting/purchase-requests/review">
                            Antrean Persetujuan
                        </Link>
                    </Button>
                </div>
            )}
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/accounting/purchase-requests?view=active">
                            Aktif
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/accounting/purchase-requests?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Purchase Request"
                        description="Cari UUID, uraian, item, atau departemen."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/accounting/purchase-requests',
                                {},
                                {
                                    preserveState: false,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            );
                        }}
                    >
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter dasar</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Cari UUID, uraian, item, atau departemen.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari Purchase Request"
                                    placeholder="Cari UUID, uraian, item, atau departemen..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/accounting/purchase-requests/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Buat Purchase Request
                            </Link>
                        </Button>
                    )}
                </div>
                {purchaseRequests.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Purchase Request"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Permintaan</th>
                                    <th className="p-3">Pemohon</th>
                                    <th className="p-3">Departemen</th>
                                    <th className="p-3">Kebutuhan</th>
                                    <th className="p-3">Item</th>
                                    <th className="p-3">Total estimasi</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseRequests.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={`/accounting/purchase-requests/${row.id}`}
                                                >
                                                    {row.request_uuid.slice(
                                                        0,
                                                        12,
                                                    )}
                                                    …
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {row.request_uuid.slice(
                                                        0,
                                                        12,
                                                    )}
                                                    …
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">{row.requester}</td>
                                        <td className="p-3">
                                            {row.department}
                                        </td>
                                        <td className="max-w-sm truncate p-3">
                                            {row.description}
                                        </td>
                                        <td className="p-3">
                                            {row.item_count}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatEstimate(
                                                row.total_estimated,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={row.status} />
                                        </td>
                                        <td className="p-3">
                                            {(row.canDelete ||
                                                row.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="purchase-request"
                                                    id={row.id}
                                                    identifier={
                                                        row.request_uuid
                                                    }
                                                    deleted={
                                                        filters.view ===
                                                        'deleted'
                                                    }
                                                />
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <RecordEmpty
                        title={
                            filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada Purchase Request'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada Purchase Request milik Anda yang cocok dengan pencarian.'
                                : 'Purchase Request yang Anda buat akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/accounting/purchase-requests/create'
                                : undefined
                        }
                        createLabel="Buat Purchase Request"
                    />
                )}
                <Pagination page={purchaseRequests} />
            </section>
        </div>
    );
}

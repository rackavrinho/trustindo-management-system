import { Head, Link, router } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Quotation = {
    id: number;
    quotation_uuid: string;
    title: string | null;
    customer: string | null;
    department?: string;
    source_type: string;
    source_calculation_uuid?: string;
    status: string;
    currency: string;
    total_amount: string;
    created_at: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    quotations: Paginated<Quotation>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canManageDeleted: boolean;
    departmentOwnershipEnabled: boolean;
};

export default function QuotationIndex({
    quotations,
    filters,
    canCreate,
    canManageDeleted,
    departmentOwnershipEnabled,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/quotations',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Quotation" />
            <PageTitle
                title="Quotation"
                description="Draft penawaran berbasis snapshot kalkulasi Trucking atau Trading."
            />
            <section className="panel p-4 sm:p-5">
                {canManageDeleted && (
                    <div className="mb-4 flex gap-2 border-b border-divider pb-4">
                        <Button
                            asChild
                            variant={
                                filters.view === 'active'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link href="/sales/quotations?view=active">
                                Aktif
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant={
                                filters.view === 'deleted'
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            <Link href="/sales/quotations?view=deleted">
                                Terhapus
                            </Link>
                        </Button>
                    </div>
                )}
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Quotation"
                        description="Cari Customer, judul, atau UUID."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/quotations',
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
                                Cari Customer, judul, atau UUID.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    aria-label="Cari quotation"
                                    className="field min-w-0 flex-1"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Cari Customer, judul, atau UUID..."
                                />
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/sales/quotations/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Buat Draft Quotation
                            </Link>
                        </Button>
                    )}
                </div>
                {quotations.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar Quotation; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[820px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Quotation</th>
                                    <th className="p-3">Customer</th>
                                    {departmentOwnershipEnabled && (
                                        <th className="p-3">Department</th>
                                    )}
                                    <th className="p-3">Sumber</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Total penawaran</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {quotations.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={`/sales/quotations/${row.id}`}
                                                >
                                                    {row.title ||
                                                        row.quotation_uuid.slice(
                                                            0,
                                                            12,
                                                        )}
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {row.title ||
                                                        row.quotation_uuid.slice(
                                                            0,
                                                            12,
                                                        )}
                                                </span>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                {row.quotation_uuid}
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            {row.customer ?? '—'}
                                        </td>
                                        {departmentOwnershipEnabled && (
                                            <td className="p-3">
                                                {row.department ??
                                                    'Belum ditetapkan'}
                                            </td>
                                        )}
                                        <td className="p-3 capitalize">
                                            {row.source_type}
                                            <div className="text-xs text-muted-foreground">
                                                {row.source_calculation_uuid?.slice(
                                                    0,
                                                    8,
                                                )}
                                                …
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                {row.status === 'released'
                                                    ? 'Released'
                                                    : row.status === 'draft'
                                                      ? 'Draft'
                                                      : row.status}
                                            </span>
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                row.total_amount,
                                                row.currency,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(row.created_at)}
                                        </td>
                                        <td className="p-3">
                                            {(row.canDelete ||
                                                row.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="quotation"
                                                    id={row.id}
                                                    identifier={
                                                        row.quotation_uuid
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
                    <div className="py-12 text-center">
                        <FileText className="mx-auto mb-3 size-8 text-muted-foreground" />
                        <p className="font-medium">
                            {filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada draft Quotation'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filters.search
                                ? 'Tidak ada draft Quotation yang cocok dengan pencarian Anda dalam cakupan akses saat ini.'
                                : canCreate
                                  ? 'Buat draft dari kalkulasi yang dapat Anda akses.'
                                  : 'Tidak ada draft Quotation yang tersedia dalam cakupan akses Anda.'}
                        </p>
                    </div>
                )}
                <Pagination page={quotations} />
            </section>
        </div>
    );
}

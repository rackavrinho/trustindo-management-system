import { Head, Link, router } from '@inertiajs/react';
import { FileText, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type VendorQuotation = {
    id: number;
    quotation_uuid: string;
    supplier_name_snapshot: string;
    vendor_reference_number: string | null;
    quotation_date: string;
    currency: string;
    amount: string;
    status: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    quotations: Paginated<VendorQuotation>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canManageDeleted: boolean;
};
export default function VendorQuotationsIndex({
    quotations,
    filters,
    canCreate,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/vendor-quotations',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Quotation Vendor" />
            <PageTitle
                title="Quotation Vendor"
                description="Daftar draft penawaran yang diterima dari Supplier/Vendor."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/purchasing/vendor-quotations?view=active">
                            Aktif
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/purchasing/vendor-quotations?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Cari Quotation Vendor"
                        description="Cari Supplier, referensi Vendor, atau UUID."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/purchasing/vendor-quotations',
                                {},
                                {
                                    preserveState: false,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            );
                        }}
                    >
                        <label className="block">
                            <span className="label">Pencarian</span>
                            <input
                                aria-label="Cari Quotation Vendor"
                                className="field w-full"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Supplier, referensi, atau UUID..."
                            />
                        </label>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/purchasing/vendor-quotations/create">
                                <Plus className="size-4" />
                                Catat Quotation Vendor
                            </Link>
                        </Button>
                    )}
                </div>
                {quotations.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Quotation Vendor"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[850px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Supplier/Vendor</th>
                                    <th className="p-3">Referensi Vendor</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Status</th>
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
                                                    href={`/purchasing/vendor-quotations/${row.id}`}
                                                >
                                                    {row.supplier_name_snapshot}
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {row.supplier_name_snapshot}
                                                </span>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                {row.quotation_uuid}
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            {row.vendor_reference_number || '—'}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(row.quotation_date)}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                row.amount,
                                                row.currency,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Draft
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {(row.canDelete ||
                                                row.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="vendor-quotation"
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
                                : 'Belum ada Quotation Vendor'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filters.search
                                ? 'Tidak ada draft yang cocok dengan pencarian dalam cakupan Anda.'
                                : 'Draft Quotation Vendor yang Anda catat akan muncul di sini.'}
                        </p>
                        {canCreate && (
                            <Link
                                className="button-primary mt-4 inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium"
                                href="/purchasing/vendor-quotations/create"
                            >
                                Catat Quotation Vendor
                            </Link>
                        )}
                    </div>
                )}
                <Pagination page={quotations} />
            </section>
        </div>
    );
}

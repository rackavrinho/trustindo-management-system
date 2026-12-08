import { Head, Link, router } from '@inertiajs/react';
import { ClipboardList, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type PurchaseOrder = {
    id: number;
    purchase_order_uuid: string;
    supplier_name_snapshot: string;
    vendor_quotation_reference_snapshot: string | null;
    draft_date: string;
    currency: string;
    total_amount: string;
    status: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    purchaseOrders: Paginated<PurchaseOrder>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canManageDeleted: boolean;
};
export default function VendorPurchaseOrdersIndex({
    purchaseOrders,
    filters,
    canCreate,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/vendor-purchase-orders',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Purchase Order (PO)" />
            <PageTitle
                title="Purchase Order (PO)"
                description="Draft PO dapat dirilis oleh Purchasing. PO released dapat menjadi referensi Goods Receipt."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/purchasing/vendor-purchase-orders?view=active">
                            Aktif
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/purchasing/vendor-purchase-orders?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Cari Vendor Purchase Order"
                        description="Cari Supplier, referensi quotation, atau UUID draft."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/purchasing/vendor-purchase-orders',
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
                                aria-label="Cari draft Purchase Order"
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
                            <Link href="/purchasing/vendor-purchase-orders/create">
                                <Plus className="size-4" />
                                Buat Draft PO
                            </Link>
                        </Button>
                    )}
                </div>
                {purchaseOrders.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Draft Purchase Order"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[850px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">ID Vendor PO</th>
                                    <th className="p-3">Supplier</th>
                                    <th className="p-3">Referensi Quotation</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Total</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseOrders.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-mono text-xs text-primary hover:underline"
                                                    href={`/purchasing/vendor-purchase-orders/${row.id}`}
                                                >
                                                    {row.purchase_order_uuid}
                                                </Link>
                                            ) : (
                                                <span className="font-mono text-xs">
                                                    {row.purchase_order_uuid}
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {row.supplier_name_snapshot}
                                        </td>
                                        <td className="p-3">
                                            {row.vendor_quotation_reference_snapshot ||
                                                '—'}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(row.draft_date)}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                row.total_amount,
                                                row.currency,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                {row.status === 'released'
                                                    ? 'Released'
                                                    : 'Draft'}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {(row.canDelete ||
                                                row.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="vendor-po"
                                                    id={row.id}
                                                    identifier={
                                                        row.purchase_order_uuid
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
                        <ClipboardList
                            aria-hidden="true"
                            className="mx-auto mb-3 size-8 text-muted-foreground"
                        />
                        <p className="font-medium">
                            {filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada Draft Purchase Order'}
                        </p>
                        <p className="mx-auto mt-1 max-w-xl text-sm text-muted-foreground">
                            {filters.search
                                ? 'Tidak ada draft yang cocok dengan pencarian dalam cakupan Anda.'
                                : 'Draft PO yang Anda buat akan muncul di sini. Draft ini bukan dokumen PO resmi dan belum diterbitkan.'}
                        </p>
                        {canCreate && (
                            <Link
                                className="button-primary mt-4 inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium"
                                href="/purchasing/vendor-purchase-orders/create"
                            >
                                Buat Draft PO
                            </Link>
                        )}
                    </div>
                )}
                <Pagination page={purchaseOrders} />
            </section>
        </div>
    );
}

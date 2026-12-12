import { Head, Link, router } from '@inertiajs/react';
import { ClipboardList, Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Receipt = {
    id: number;
    receipt_uuid: string;
    vendor_purchase_order_id: number;
    purchase_order_uuid_snapshot: string;
    supplier_name_snapshot: string;
    recorded_date: string;
    status: string;
};
export default function GoodsReceiptsIndex({
    receipts,
    filters,
    canCreate,
}: {
    receipts: Paginated<Receipt>;
    filters: { search: string };
    canCreate: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/goods-receipts',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Penerimaan Barang" />
            <PageTitle
                title="Penerimaan Barang"
                description="Catatan kuantitas sementara berdasarkan Vendor PO released. Receipt lama tetap dapat dibaca; catatan baru belum diverifikasi dan bukan bukti penerimaan resmi."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Cari Draft Penerimaan"
                        description="Cari ID catatan, ID PO, atau Supplier."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/purchasing/goods-receipts',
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
                                aria-label="Cari draft penerimaan"
                                className="field w-full"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="ID catatan, ID PO, atau Supplier..."
                            />
                        </label>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/purchasing/goods-receipts/create">
                                <Plus className="size-4" />
                                Catat Draft Penerimaan
                            </Link>
                        </Button>
                    )}
                </div>
                {receipts.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar draft catatan penerimaan"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[800px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">ID Catatan</th>
                                    <th className="p-3">Referensi Vendor PO</th>
                                    <th className="p-3">Supplier</th>
                                    <th className="p-3">Tanggal Catatan</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {receipts.data.map((receipt) => (
                                    <tr
                                        key={receipt.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-mono text-xs">
                                                {receipt.receipt_uuid}
                                            </span>
                                        </td>
                                        <td className="p-3 font-mono text-xs">
                                            {
                                                receipt.purchase_order_uuid_snapshot
                                            }
                                        </td>
                                        <td className="p-3">
                                            {receipt.supplier_name_snapshot}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(receipt.recorded_date)}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Draft · sementara
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/purchasing/goods-receipts/${receipt.id}`}
                                                    label="Lihat Goods Receipt"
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
                            {filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada draft catatan penerimaan'}
                        </p>
                        <p className="mx-auto mt-1 max-w-xl text-sm text-muted-foreground">
                            {filters.search
                                ? 'Tidak ada catatan yang cocok dengan pencarian dalam cakupan Anda.'
                                : 'Catatan hanya merekam kuantitas sementara. Status Vendor PO tidak berubah; data ini tidak mengubah stok dan belum membuktikan penerimaan resmi.'}
                        </p>
                        {canCreate && (
                            <Link
                                className="button-primary mt-4 inline-flex min-h-10 items-center rounded-md px-4 text-sm font-medium"
                                href="/purchasing/goods-receipts/create"
                            >
                                Catat Draft Penerimaan
                            </Link>
                        )}
                    </div>
                )}
                <Pagination page={receipts} />
            </section>
        </div>
    );
}

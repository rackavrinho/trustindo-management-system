import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Row = {
    id: number;
    external_po_number: string;
    po_date: string;
    customer: string;
    currency: string;
    order_amount: string;
    quotation_count: number;
    status: string;
    received_at: string;
    created_at: string;
};
type Props = {
    purchaseOrders: Paginated<Row>;
    filters: { search: string };
    canCreate: boolean;
};
export default function CustomerPosIndex({
    purchaseOrders,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/customer-pos',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="PO Customer" />
            <PageTitle
                title="PO Customer"
                description="Pencatatan PO yang diterima dari Customer; status dicatat bukan verifikasi atau approval."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter PO Customer"
                        description="Cari nomor PO, Customer, atau Quotation."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/customer-pos',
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
                                Cari nomor PO, Customer, atau Quotation.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari PO Customer"
                                    placeholder="Cari nomor PO, Customer, atau Quotation..."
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
                            <Link href="/sales/customer-pos/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Catat PO
                            </Link>
                        </Button>
                    )}
                </div>
                {purchaseOrders.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar PO Customer; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[780px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Nomor PO</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Tanggal PO</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Quotation</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {purchaseOrders.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {row.external_po_number}
                                            </span>
                                        </td>
                                        <td className="p-3">{row.customer}</td>
                                        <td className="p-3">
                                            {formatDate(row.po_date)}
                                        </td>
                                        <td className="p-3">
                                            {formatMoney(
                                                row.order_amount,
                                                row.currency,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {row.quotation_count}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={row.status} />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/sales/customer-pos/${row.id}`}
                                                    label="Lihat Customer PO"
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
                    <RecordEmpty
                        title={
                            filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada PO Customer'
                        }
                        description={
                            filters.search
                                ? `Tidak ada PO Customer yang cocok dengan pencarian Anda.`
                                : 'Data akan muncul di sini sesuai izin dan cakupan akses Anda.'
                        }
                        createHref={
                            canCreate ? '/sales/customer-pos/create' : undefined
                        }
                        createLabel="Catat PO Customer"
                    />
                )}
                <Pagination page={purchaseOrders} />
            </section>
        </div>
    );
}

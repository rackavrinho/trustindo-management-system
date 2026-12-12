import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { formatDate } from '@/lib/sales-format';
type Row = {
    id: number;
    delivery_uuid: string;
    external_po_number: string;
    customer: string;
    delivery_date: string;
    destination_address: string;
    status: string;
    created_at: string;
};
type Props = {
    deliveryNotes: Paginated<Row>;
    filters: { search: string };
    canCreate: boolean;
};
export default function DeliveryNotesIndex({
    deliveryNotes,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/delivery-notes',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Surat Jalan" />
            <PageTitle
                title="Surat Jalan"
                description="Catatan pengiriman barang. Status dicatat tidak menyatakan barang telah diterima Customer."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Surat Jalan"
                        description="Cari nomor PO, Customer, atau UUID."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/delivery-notes',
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
                                Cari nomor PO, Customer, atau UUID.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari Surat Jalan"
                                    placeholder="Cari nomor PO, Customer, atau UUID..."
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
                            <Link href="/sales/delivery-notes/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Catat Pengiriman
                            </Link>
                        </Button>
                    )}
                </div>
                {deliveryNotes.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar Surat Jalan; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Surat Jalan</th>
                                    <th className="p-3">Nomor PO</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Tujuan</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {deliveryNotes.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {row.delivery_uuid.slice(0, 12)}
                                                …
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {row.external_po_number}
                                        </td>
                                        <td className="p-3">{row.customer}</td>
                                        <td className="p-3">
                                            {formatDate(row.delivery_date)}
                                        </td>
                                        <td className="max-w-xs truncate p-3">
                                            {row.destination_address}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={row.status} />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/sales/delivery-notes/${row.id}`}
                                                    label="Lihat Surat Jalan"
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
                                : 'Belum ada Surat Jalan'
                        }
                        description={
                            filters.search
                                ? `Tidak ada catatan Surat Jalan yang cocok dengan pencarian Anda.`
                                : 'Data akan muncul di sini sesuai izin dan cakupan akses Anda.'
                        }
                        createHref={
                            canCreate
                                ? '/sales/delivery-notes/create'
                                : undefined
                        }
                        createLabel="Catat Surat Jalan"
                    />
                )}
                <Pagination page={deliveryNotes} />
            </section>
        </div>
    );
}

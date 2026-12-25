import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { Amount, RecordEmpty, StatusBadge } from '@/components/sales-records';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';
type Invoice = {
    id: number;
    invoice_uuid: string;
    draft_date: string;
    customer: string | null;
    currency: string;
    total_amount: string;
    status: string;
    created_at: string;
};
type Props = {
    invoices: Paginated<Invoice>;
    filters: { search: string };
    canCreate: boolean;
};
export default function CustomerInvoicesIndex({
    invoices,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/customer-invoices',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Invoice Customer" />
            <PageTitle
                title="Invoice Customer"
                description="Draft invoice menggunakan nominal PO sebagai referensi awal."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Invoice Customer"
                        description="Cari berdasarkan UUID, Customer, atau nomor PO."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/customer-invoices',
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
                                Cari berdasarkan UUID, Customer, atau nomor PO.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari draft invoice"
                                    placeholder="Cari UUID, Customer, atau nomor PO..."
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
                            <Link href="/sales/customer-invoices/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Buat Draft Invoice
                            </Link>
                        </Button>
                    )}
                </div>
                {invoices.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar Invoice Customer; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[720px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Draft Invoice</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Tanggal draft</th>
                                    <th className="p-3">Nominal referensi</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {invoices.data.map((invoice) => (
                                    <tr
                                        key={invoice.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {invoice.invoice_uuid.slice(
                                                    0,
                                                    12,
                                                )}
                                                …
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {invoice.customer ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(invoice.draft_date)}
                                        </td>
                                        <td className="p-3">
                                            <Amount
                                                amount={invoice.total_amount}
                                                currency={invoice.currency}
                                            />
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge
                                                status={invoice.status}
                                            />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/sales/customer-invoices/${invoice.id}`}
                                                    label="Lihat Draft Invoice"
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
                                : 'Belum ada draft Invoice'
                        }
                        description={
                            filters.search
                                ? `Tidak ada draft Invoice yang cocok dengan pencarian Anda.`
                                : 'Data akan muncul di sini sesuai izin dan cakupan akses Anda.'
                        }
                        createHref={
                            canCreate
                                ? '/sales/customer-invoices/create'
                                : undefined
                        }
                        createLabel="Buat Draft Invoice"
                    />
                )}
                <Pagination page={invoices} />
            </section>
        </div>
    );
}

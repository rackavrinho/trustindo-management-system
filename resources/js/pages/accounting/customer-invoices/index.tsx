import { Head, router } from '@inertiajs/react';
import { Eye } from 'lucide-react';

import { type FormEvent, useState } from 'react';
import { Amount, RecordEmpty, StatusBadge } from '@/components/sales-records';
import { TableRowAction } from '@/components/table-row-action';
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
    created_by: string | null;
};
type Props = { invoices: Paginated<Invoice>; filters: { search: string } };

export default function AccountingCustomerInvoicesIndex({
    invoices,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/customer-invoices',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Invoice Customer · Accounting" />
            <PageTitle
                title="Invoice Customer"
                description="Draft Invoice Customer yang dapat dibaca Accounting. Tampilan ini hanya baca; invoice belum diterbitkan atau dikirim."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Invoice Customer"
                        description="Cari UUID, Customer, atau nomor PO."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/accounting/customer-invoices',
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
                                Cari UUID, Customer, atau nomor PO.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari draft Invoice Customer"
                                    placeholder="Cari UUID, Customer, atau nomor PO..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                        </section>
                    </FilterSheet>
                </div>
                {invoices.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar draft Invoice Customer"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[780px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Draft Invoice</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Tanggal draft</th>
                                    <th className="p-3">Nominal referensi</th>
                                    <th className="p-3">Pembuat</th>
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
                                            {invoice.created_by ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge
                                                status={invoice.status}
                                            />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/accounting/customer-invoices/${invoice.id}`}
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
                                : 'Belum ada Draft Invoice'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada draft yang cocok dengan pencarian.'
                                : 'Draft Invoice Customer akan muncul sesuai permission Accounting Anda.'
                        }
                    />
                )}
                <Pagination page={invoices} />
            </section>
        </div>
    );
}

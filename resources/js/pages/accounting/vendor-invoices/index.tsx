import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type VendorInvoice = {
    id: number;
    invoice_uuid: string;
    vendor_name: string;
    vendor_invoice_number: string;
    invoice_date: string;
    amount: string;
    currency: string;
    requester: string;
    department: string;
    status: string;
};
type Props = {
    vendorInvoices: Paginated<VendorInvoice>;
    filters: { search: string };
    canCreate: boolean;
    positionAssignmentRequired: boolean;
};
function amount(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function VendorInvoicesIndex({
    vendorInvoices,
    filters,
    canCreate,
    positionAssignmentRequired,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/vendor-invoices',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Invoice Vendor" />
            <PageTitle
                title="Invoice Vendor"
                description="Pencatatan draft invoice yang diterima dari Vendor. Draft ini belum diverifikasi, disetujui, atau dibayar."
            />
            {positionAssignmentRequired && (
                <Alert>
                    <AlertDescription>
                        Super Admin memerlukan jabatan aktif pada Department
                        Accounting untuk membuat Invoice Vendor di modul ini.
                        Hubungi Super Admin pengelola akun untuk memperbarui
                        penempatan.
                    </AlertDescription>
                </Alert>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Invoice Vendor"
                        description="Cari Vendor, nomor invoice, atau UUID."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/accounting/vendor-invoices',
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
                                Cari Vendor, nomor invoice, atau UUID.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari Invoice Vendor"
                                    placeholder="Cari Vendor, nomor invoice, atau UUID..."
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
                            <Link href="/accounting/vendor-invoices/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Catat Invoice Vendor
                            </Link>
                        </Button>
                    )}
                </div>
                {vendorInvoices.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Invoice Vendor"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Vendor</th>
                                    <th className="p-3">Nomor Invoice</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Departemen</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {vendorInvoices.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {row.vendor_name}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {row.vendor_invoice_number}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(row.invoice_date)}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {row.currency} {amount(row.amount)}
                                        </td>
                                        <td className="p-3">
                                            {row.department}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={row.status} />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/accounting/vendor-invoices/${row.id}`}
                                                    label="Lihat Invoice Vendor"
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
                                : 'Belum ada Invoice Vendor'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada draft milik Anda yang cocok dengan pencarian.'
                                : 'Draft Invoice Vendor yang Anda catat akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/accounting/vendor-invoices/create'
                                : undefined
                        }
                        createLabel="Catat Invoice Vendor"
                    />
                )}
                <Pagination page={vendorInvoices} />
            </section>
        </div>
    );
}

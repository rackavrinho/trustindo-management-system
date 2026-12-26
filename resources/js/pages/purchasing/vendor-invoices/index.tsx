import { Head, Link, router } from '@inertiajs/react';
import { Eye, FileText, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { TableRowAction } from '@/components/table-row-action';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type VendorInvoice = {
    id: number;
    invoice_uuid: string;
    vendor_name: string;
    vendor_invoice_number: string;
    invoice_date: string;
    amount: string;
    currency: string;
    status: string;
};
type Props = {
    vendorInvoices: Paginated<VendorInvoice>;
    filters: { search: string };
    sharingPolicyAvailable: boolean;
    canCreate: boolean;
    positionAssignmentRequired: boolean;
    createAccessRequired: boolean;
};

export default function PurchasingVendorInvoicesIndex({
    vendorInvoices,
    filters,
    sharingPolicyAvailable,
    canCreate,
    positionAssignmentRequired,
    createAccessRequired,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/vendor-invoices',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Invoice Vendor" />
            <PageTitle
                title="Invoice Vendor"
                description="Tampilan read-only atas draft Invoice Vendor yang tersedia dalam scope Accounting."
            />
            {positionAssignmentRequired && (
                <Alert>
                    <AlertDescription>
                        Super Admin memerlukan jabatan aktif pada Department
                        Purchasing untuk mencatat Invoice Vendor di modul ini.
                        Hubungi Super Admin pengelola akun untuk memperbarui
                        penempatan.
                    </AlertDescription>
                </Alert>
            )}
            {createAccessRequired && (
                <Alert>
                    <AlertDescription>
                        Untuk membuat Invoice Vendor, Super Admin memerlukan
                        Module Access Purchasing, izin membuat Invoice Vendor,
                        dan izin melihat Supplier. Module Access Accounting juga
                        diperlukan untuk membuka daftar ini. Minta pengelola
                        akun meninjau konfigurasi akses jika salah satu belum
                        tersedia.
                    </AlertDescription>
                </Alert>
            )}
            {canCreate && (
                <div className="flex justify-end">
                    <Link
                        className="button-primary rounded-md px-4 py-2 text-sm"
                        href="/purchasing/vendor-invoices/create"
                    >
                        Catat Invoice Vendor
                    </Link>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end border-b border-divider pb-4">
                    <FilterSheet
                        title="Cari Invoice Vendor"
                        description="Pencarian dibatasi pada data yang diizinkan oleh scope Accounting."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/purchasing/vendor-invoices',
                                {},
                                {
                                    preserveState: false,
                                    preserveScroll: true,
                                    replace: true,
                                },
                            );
                        }}
                    >
                        <form onSubmit={submit} className="space-y-3">
                            <label className="block">
                                <span className="label">Pencarian</span>
                                <input
                                    aria-label="Cari Invoice Vendor"
                                    className="field w-full"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Nama vendor, nomor, atau UUID..."
                                />
                            </label>
                            <button
                                type="submit"
                                className="button-primary inline-flex min-h-10 items-center gap-2 rounded-md px-4 text-sm font-medium"
                            >
                                <Search className="size-4" />
                                Cari
                            </button>
                        </form>
                    </FilterSheet>
                </div>
                {vendorInvoices.data.length > 0 ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Invoice Vendor"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[800px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Vendor</th>
                                    <th className="p-3">Nomor Invoice</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {vendorInvoices.data.map((invoice) => (
                                    <tr
                                        key={invoice.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {invoice.vendor_name}
                                            </span>
                                            <div className="text-xs text-muted-foreground">
                                                {invoice.invoice_uuid}
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            {invoice.vendor_invoice_number}
                                        </td>
                                        <td className="p-3">
                                            {formatDate(invoice.invoice_date)}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                invoice.amount,
                                                invoice.currency,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Draft
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/purchasing/vendor-invoices/${invoice.id}`}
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
                    <div className="py-12 text-center" role="status">
                        <FileText className="mx-auto mb-3 size-8 text-muted-foreground" />
                        <p className="font-medium">
                            {filters.search
                                ? 'Tidak ditemukan'
                                : sharingPolicyAvailable
                                  ? 'Belum ada Invoice Vendor dalam scope Anda'
                                  : 'Integrasi data lintas departemen belum tersedia'}
                        </p>
                        <p className="mx-auto mt-1 max-w-xl text-sm text-muted-foreground">
                            {sharingPolicyAvailable
                                ? 'Invoice Vendor hanya ditampilkan jika pengguna berwenang melihatnya berdasarkan scope Accounting yang berlaku.'
                                : 'Invoice Vendor Accounting belum dibagikan kepada scope Purchasing. Halaman ini tidak memperluas izin atau menampilkan data lintas departemen.'}
                        </p>
                    </div>
                )}
                <Pagination page={vendorInvoices} />
            </section>
        </div>
    );
}

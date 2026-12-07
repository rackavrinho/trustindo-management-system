import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeftRight, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney, statusLabel } from '@/lib/sales-format';
import { FilterSheet } from '@/components/filter-sheet';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';

type Calculation = {
    id: number;
    calculation_uuid: string;
    transaction_name: string;
    customer: string | null;
    status: string;
    currency: string;
    total_capital: string;
    selling_price: string;
    created_at: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    calculations: Paginated<Calculation>;
    filters: {
        search: string;
        status: string | null;
        view: 'active' | 'deleted';
    };
    statuses: Record<string, string>;
    canCreate: boolean;
    canManageDeleted: boolean;
};

export default function TradingIndex({
    calculations,
    filters,
    statuses,
    canCreate,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status ?? '');
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/trading',
            {
                search: search || undefined,
                status: status || undefined,
                view: filters.view,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const resetFilters = () => {
        setSearch('');
        setStatus('');
        router.get(
            '/sales/trading',
            {},
            { preserveState: false, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Kalkulator Trading" />
            <PageTitle
                title="Kalkulator Trading"
                description="Kalkulasi item dan biaya tambahan dengan status yang ditampilkan sesuai snapshot."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/sales/trading?view=active">Aktif</Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/sales/trading?view=deleted">Terhapus</Link>
                    </Button>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter kalkulasi Trading"
                        description="Cari transaksi dan batasi hasil berdasarkan status."
                        onApply={submit}
                        onReset={resetFilters}
                    >
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter dasar</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Cari berdasarkan nama transaksi atau Customer.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    aria-label="Cari transaksi trading"
                                    className="field"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Cari transaksi atau Customer..."
                                />
                            </label>
                        </section>
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter lanjutan</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Batasi hasil berdasarkan status kalkulasi.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Status</span>
                                <select
                                    aria-label="Filter status"
                                    className="field"
                                    value={status}
                                    onChange={(event) =>
                                        setStatus(event.target.value)
                                    }
                                >
                                    <option value="">Semua status</option>
                                    {Object.entries(statuses).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/sales/trading/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Kalkulasi Baru
                            </Link>
                        </Button>
                    )}
                </div>
                {calculations.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar kalkulasi Trading; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[800px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Transaksi</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Modal</th>
                                    <th className="p-3">Harga Jual</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {calculations.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={`/sales/trading/${row.id}`}
                                                >
                                                    {row.transaction_name}
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {row.transaction_name}
                                                </span>
                                            )}
                                            <div className="text-xs text-muted-foreground">
                                                {row.calculation_uuid.slice(
                                                    0,
                                                    8,
                                                )}
                                                …
                                            </div>
                                        </td>
                                        <td className="p-3">
                                            {row.customer ?? 'Tanpa Customer'}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                {statusLabel(row.status)}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {formatMoney(
                                                row.total_capital,
                                                row.currency,
                                            )}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                row.selling_price,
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
                                                    type="trading-calculation"
                                                    id={row.id}
                                                    identifier={
                                                        row.calculation_uuid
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
                        <ArrowLeftRight className="mx-auto mb-3 size-8 text-muted-foreground" />
                        <p className="font-medium">
                            {filters.search || filters.status
                                ? 'Tidak ditemukan'
                                : 'Belum ada kalkulasi Trading'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filters.search || filters.status
                                ? 'Tidak ada kalkulasi yang cocok dengan filter dan cakupan akses Anda.'
                                : canCreate
                                  ? 'Buat kalkulasi untuk menyimpan rincian modal dan hasil Trading.'
                                  : 'Tidak ada kalkulasi Trading yang tersedia dalam cakupan akses Anda.'}
                        </p>
                    </div>
                )}
                <Pagination page={calculations} />
            </section>
        </div>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Truck, Plus } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Calculation = {
    id: number;
    calculation_uuid: string;
    customer: string | null;
    vehicle_unit: string;
    pickup: string | null;
    destination_count: number;
    currency: string;
    total_capital: string;
    selling_price: string;
    created_at: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    calculations: Paginated<Calculation>;
    canCreate: boolean;
    canManageDeleted: boolean;
};

export default function TruckingIndex({
    calculations,
    canCreate,
    canManageDeleted,
    filters,
}: Props & { filters: { search: string; view: 'active' | 'deleted' } }) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/trucking',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Kalkulator Trucking" />
            <PageTitle
                title="Kalkulator Trucking"
                description="Simpan kalkulasi biaya dan harga sebagai snapshot historis."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/sales/trucking?view=active">Aktif</Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/sales/trucking?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Kalkulator Trucking"
                        description="Cari UUID kalkulasi."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/trucking',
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
                                Cari UUID kalkulasi.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    aria-label="Cari kalkulasi trucking"
                                    className="field min-w-0 flex-1"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Cari UUID kalkulasi..."
                                />
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/sales/trucking/create">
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
                        aria-label="Daftar kalkulasi Trucking; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Kalkulasi</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Kendaraan / Rute</th>
                                    <th className="p-3">Total Modal</th>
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
                                                    href={`/sales/trucking/${row.id}`}
                                                >
                                                    {row.calculation_uuid.slice(
                                                        0,
                                                        8,
                                                    )}
                                                    …
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {row.calculation_uuid.slice(
                                                        0,
                                                        8,
                                                    )}
                                                    …
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {row.customer ?? 'Tanpa Customer'}
                                        </td>
                                        <td className="p-3">
                                            {row.vehicle_unit}
                                            <div className="text-xs text-muted-foreground">
                                                {row.pickup ?? 'Pickup'} ·{' '}
                                                {row.destination_count} tujuan
                                            </div>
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
                                                    type="trucking-calculation"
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
                        <Truck className="mx-auto mb-3 size-8 text-muted-foreground" />
                        <p className="font-medium">
                            {filters.search
                                ? 'Tidak ditemukan'
                                : 'Belum ada kalkulasi Trucking'}
                        </p>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {filters.search
                                ? 'Tidak ada kalkulasi yang cocok dengan pencarian Anda dalam cakupan akses saat ini.'
                                : canCreate
                                  ? 'Buat kalkulasi untuk menyimpan biaya, hasil, dan snapshot Trucking.'
                                  : 'Tidak ada kalkulasi Trucking yang tersedia dalam cakupan akses Anda.'}
                        </p>
                    </div>
                )}
                <Pagination page={calculations} />
            </section>
        </div>
    );
}

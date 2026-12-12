import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';
import { FilterSheet } from '@/components/filter-sheet';

type Movement = {
    id: number;
    movement_uuid: string;
    bank_name: string;
    account_number_masked: string;
    transaction_date: string;
    direction: 'inflow' | 'outflow';
    amount: string;
    currency: string;
    verification_status: 'unverified';
    matching_status: 'unmatched';
};
type Account = { id: number; bank_name: string; account_number_masked: string };
type Props = {
    movements: Paginated<Movement>;
    accounts: Account[];
    filters: {
        search: string;
        account_id: string;
        date_from: string;
        date_to: string;
    };
    canCreate: boolean;
};
function amount(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function ReconciliationIndex({
    movements,
    accounts,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [accountId, setAccountId] = useState(filters.account_id);
    const [dateFrom, setDateFrom] = useState(filters.date_from);
    const [dateTo, setDateTo] = useState(filters.date_to);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/reconciliation',
            {
                search: search || undefined,
                account_id: accountId || undefined,
                date_from: dateFrom || undefined,
                date_to: dateTo || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const resetFilters = () => {
        setSearch('');
        setAccountId('');
        setDateFrom('');
        setDateTo('');
        router.get(
            '/accounting/reconciliation',
            {},
            { preserveState: false, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Rekonsiliasi" />
            <PageTitle
                title="Rekonsiliasi"
                description="Referensi mutasi rekening yang dicatat manual untuk persiapan rekonsiliasi. Semua catatan belum diverifikasi dan belum dicocokkan."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter rekonsiliasi"
                        description="Cari dan batasi referensi mutasi berdasarkan rekening serta tanggal."
                        onApply={submit}
                        onReset={resetFilters}
                    >
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter dasar</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Cari UUID, referensi, atau keterangan mutasi.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field"
                                    aria-label="Cari referensi mutasi"
                                    placeholder="Cari UUID, referensi, atau keterangan..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                        </section>
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter lanjutan</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Batasi berdasarkan rekening dan rentang tanggal.
                            </p>
                            <div className="mt-4 space-y-4">
                                <label className="block">
                                    <span className="label">Rekening</span>
                                    <select
                                        className="field"
                                        aria-label="Filter rekening"
                                        value={accountId}
                                        onChange={(event) =>
                                            setAccountId(event.target.value)
                                        }
                                    >
                                        <option value="">
                                            Semua rekening yang dapat diakses
                                        </option>
                                        {accounts.map((account) => (
                                            <option
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.bank_name} ·{' '}
                                                {account.account_number_masked}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <label>
                                        <span className="label">
                                            Dari tanggal
                                        </span>
                                        <input
                                            className="field"
                                            aria-label="Filter dari tanggal"
                                            type="date"
                                            value={dateFrom}
                                            onChange={(event) =>
                                                setDateFrom(event.target.value)
                                            }
                                        />
                                    </label>
                                    <label>
                                        <span className="label">
                                            Sampai tanggal
                                        </span>
                                        <input
                                            className="field"
                                            aria-label="Filter sampai tanggal"
                                            type="date"
                                            value={dateTo}
                                            onChange={(event) =>
                                                setDateTo(event.target.value)
                                            }
                                        />
                                    </label>
                                </div>
                            </div>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/accounting/reconciliation/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Catat Referensi Mutasi
                            </Link>
                        </Button>
                    )}
                </div>
                {movements.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar referensi mutasi"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Rekening</th>
                                    <th className="p-3">Arah</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Verifikasi</th>
                                    <th className="p-3">Pencocokan</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {movements.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {formatDate(
                                                    row.transaction_date,
                                                )}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {row.bank_name} ·{' '}
                                            <span className="font-mono">
                                                {row.account_number_masked}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {row.direction === 'inflow'
                                                ? 'Uang masuk'
                                                : 'Uang keluar'}
                                        </td>
                                        <td className="p-3 font-semibold">
                                            {row.currency} {amount(row.amount)}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Belum diverifikasi
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                                                Belum dicocokkan
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/accounting/reconciliation/${row.id}`}
                                                    label="Lihat Mutasi"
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
                            filters.search ||
                            filters.account_id ||
                            filters.date_from ||
                            filters.date_to
                                ? 'Tidak ditemukan'
                                : 'Belum ada referensi mutasi'
                        }
                        description={
                            filters.search ||
                            filters.account_id ||
                            filters.date_from ||
                            filters.date_to
                                ? 'Tidak ada catatan milik Anda yang sesuai filter.'
                                : 'Catatan referensi mutasi yang Anda buat akan muncul di sini; catatan ini bukan bukti transaksi bank terverifikasi.'
                        }
                        createHref={
                            canCreate
                                ? '/accounting/reconciliation/create'
                                : undefined
                        }
                        createLabel="Catat Referensi Mutasi"
                    />
                )}
                <Pagination page={movements} />
            </section>
        </div>
    );
}

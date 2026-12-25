import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type PaymentRequest = {
    id: number;
    request_uuid: string;
    requester: string;
    department: string;
    payment_purpose: string;
    recipient: string;
    amount: string;
    currency: string;
    requested_at: string;
    status: string;
};
type Props = {
    paymentRequests: Paginated<PaymentRequest>;
    filters: { search: string };
    canCreate: boolean;
};
export default function PaymentRequestsIndex({
    paymentRequests,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/accounting/payment-requests',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Payment Request" />
            <PageTitle
                title="Payment Request"
                description="Draft permintaan pembayaran milik Anda. Draft ini tidak memindahkan uang atau mengubah saldo."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Payment Request"
                        description="Cari UUID, tujuan, penerima, atau departemen."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/accounting/payment-requests',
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
                                Cari UUID, tujuan, penerima, atau departemen.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari Payment Request"
                                    placeholder="Cari UUID, tujuan, penerima, atau departemen..."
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
                            <Link href="/accounting/payment-requests/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Buat Payment Request
                            </Link>
                        </Button>
                    )}
                </div>
                {paymentRequests.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Payment Request"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Permintaan</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Tujuan pembayaran</th>
                                    <th className="p-3">Penerima</th>
                                    <th className="p-3">Nominal</th>
                                    <th className="p-3">Departemen</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {paymentRequests.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {row.request_uuid.slice(0, 12)}…
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {formatDate(row.requested_at)}
                                        </td>
                                        <td className="max-w-xs truncate p-3">
                                            {row.payment_purpose}
                                        </td>
                                        <td className="p-3">{row.recipient}</td>
                                        <td className="p-3 font-semibold">
                                            {formatMoney(
                                                row.amount,
                                                row.currency,
                                            )}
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
                                                    href={`/accounting/payment-requests/${row.id}`}
                                                    label="Lihat Permintaan Pembayaran"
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
                                : 'Belum ada Payment Request'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada draft milik Anda yang cocok dengan pencarian.'
                                : 'Draft Payment Request yang Anda buat akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/accounting/payment-requests/create'
                                : undefined
                        }
                        createLabel="Buat Payment Request"
                    />
                )}
                <Pagination page={paymentRequests} />
            </section>
        </div>
    );
}

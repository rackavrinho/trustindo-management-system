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
    completion_uuid: string;
    external_po_number: string;
    customer: string;
    completion_date: string;
    service_description: string;
    status: string;
};
type Props = {
    serviceCompletions: Paginated<Row>;
    filters: { search: string };
    canCreate: boolean;
};
export default function ServiceCompletionsIndex({
    serviceCompletions,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/sales/service-completions',
            { search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Penyelesaian Jasa" />
            <PageTitle
                title="Penyelesaian Jasa"
                description="Pencatatan pekerjaan jasa terpisah dari Surat Jalan barang."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Penyelesaian Jasa"
                        description="Cari PO, Customer, atau uraian pekerjaan."
                        onApply={submit}
                        onReset={() => {
                            setSearch('');
                            router.get(
                                '/sales/service-completions',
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
                                Cari PO, Customer, atau uraian pekerjaan.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field min-w-0 flex-1"
                                    aria-label="Cari penyelesaian jasa"
                                    placeholder="Cari PO, Customer, atau uraian pekerjaan..."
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
                            <Link href="/sales/service-completions/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Catat Penyelesaian
                            </Link>
                        </Button>
                    )}
                </div>
                {serviceCompletions.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        role="region"
                        aria-label="Daftar penyelesaian jasa; geser mendatar untuk melihat semua kolom"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[760px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Catatan pekerjaan</th>
                                    <th className="p-3">Nomor PO</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Tanggal</th>
                                    <th className="p-3">Uraian</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {serviceCompletions.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {row.completion_uuid.slice(
                                                    0,
                                                    12,
                                                )}
                                                …
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {row.external_po_number}
                                        </td>
                                        <td className="p-3">{row.customer}</td>
                                        <td className="p-3">
                                            {formatDate(row.completion_date)}
                                        </td>
                                        <td className="max-w-sm truncate p-3">
                                            {row.service_description}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge status={row.status} />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/sales/service-completions/${row.id}`}
                                                    label="Lihat Catatan Pekerjaan"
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
                                : 'Belum ada catatan penyelesaian jasa'
                        }
                        description={
                            filters.search
                                ? `Tidak ada catatan penyelesaian jasa yang cocok dengan pencarian Anda.`
                                : 'Data akan muncul di sini sesuai izin dan cakupan akses Anda.'
                        }
                        createHref={
                            canCreate
                                ? '/sales/service-completions/create'
                                : undefined
                        }
                        createLabel="Catat Penyelesaian Jasa"
                    />
                )}
                <Pagination page={serviceCompletions} />
            </section>
        </div>
    );
}

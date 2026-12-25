import { Head, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { CustomerForm } from '@/components/customer-form';
import type { CustomerUserOption } from '@/components/customer-form';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { FilterSheet } from '@/components/filter-sheet';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
import customersRoutes from '@/routes/sales/customers';

type CustomerRow = {
    id: number;
    customer_code: string | null;
    name: string;
    responsible_user: { id: number; name: string } | null;
    created_at: string | null;
    canUpdate: boolean;
};

type Props = {
    customers: Paginated<CustomerRow>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    responsibleUsers: CustomerUserOption[];
};

function formatDate(value: string | null): string {
    if (!value) return '—';

    const date = new Date(value);

    return Number.isNaN(date.getTime())
        ? '—'
        : new Intl.DateTimeFormat('id-ID', {
              day: '2-digit',
              month: 'long',
              year: 'numeric',
          }).format(date);
}

export default function CustomerIndex({
    customers,
    filters,
    canCreate,
    responsibleUsers,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [isCreateOpen, setIsCreateOpen] = useState(false);

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            customersRoutes.index.url(),
            { search: search.trim() || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resetSearch = () => {
        setSearch('');
        router.get(
            customersRoutes.index.url(),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const emptyMessage = filters.search
        ? `Tidak ada Customer yang cocok dengan “${filters.search}”.`
        : 'Belum ada Customer yang dapat ditampilkan.';

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Manajemen Customer" />
            <PageTitle
                title="Manajemen Customer"
                description="Kelola dan temukan perusahaan pelanggan TRUSTINDO AI."
            />

            {canCreate && (
                <CustomerForm
                    mode="create"
                    responsibleUsers={responsibleUsers}
                    open={isCreateOpen}
                    onOpenChange={setIsCreateOpen}
                />
            )}

            <section className="panel min-w-0 p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Customer"
                        description="Cari nama atau kode Customer."
                        onApply={submitSearch}
                        onReset={resetSearch}
                    >
                        <section className="rounded-xl border border-divider p-4">
                            <h2 className="font-medium">Filter dasar</h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Cari berdasarkan nama atau kode Customer.
                            </p>
                            <label className="mt-4 block">
                                <span className="label">Pencarian</span>
                                <input
                                    aria-label="Cari berdasarkan nama atau kode Customer"
                                    className="field"
                                    value={search}
                                    placeholder="Cari nama atau kode Customer..."
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button
                            type="button"
                            onClick={() => setIsCreateOpen(true)}
                        >
                            <Plus aria-hidden="true" className="mr-2 size-4" />
                            Tambah Customer
                        </Button>
                    )}
                </div>

                {customers.data.length ? (
                    <>
                        <div className="hidden min-w-0 overflow-x-auto md:block">
                            <table className="w-full min-w-[680px] table-fixed text-left text-sm">
                                <thead>
                                    <tr className="text-muted-foreground">
                                        <th className="w-[17%] px-3 py-3 font-medium">
                                            Kode Customer
                                        </th>
                                        <th className="w-[32%] px-3 py-3 font-medium">
                                            Nama Perusahaan
                                        </th>
                                        <th className="w-[21%] px-3 py-3 font-medium">
                                            Penanggung Jawab
                                        </th>
                                        <th className="w-[20%] px-3 py-3 font-medium">
                                            Tanggal Dibuat
                                        </th>
                                        <th className="w-[10%] px-3 py-3 text-right font-medium">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {customers.data.map((customer) => (
                                        <tr
                                            key={customer.id}
                                            className="border-t border-divider"
                                        >
                                            <td className="px-3 py-3 font-medium [overflow-wrap:anywhere]">
                                                {customer.customer_code ||
                                                    'Belum tersedia'}
                                            </td>
                                            <td className="px-3 py-3 font-medium [overflow-wrap:anywhere]">
                                                {customer.name}
                                            </td>
                                            <td className="px-3 py-3 [overflow-wrap:anywhere] text-muted-foreground">
                                                {customer.responsible_user
                                                    ?.name ??
                                                    'Belum ditentukan'}
                                            </td>
                                            <td className="px-3 py-3 [overflow-wrap:anywhere] text-muted-foreground">
                                                {formatDate(
                                                    customer.created_at,
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <div className="flex items-center justify-end gap-1">
                                                    <TableRowAction
                                                        href={customersRoutes.show.url(
                                                            customer.id,
                                                        )}
                                                        label={`Lihat Customer ${customer.name}`}
                                                        icon={Eye}
                                                    />
                                                    {customer.canUpdate && (
                                                        <TableRowAction
                                                            href={`${customersRoutes.show.url(customer.id)}?action=edit`}
                                                            label={`Edit Customer ${customer.name}`}
                                                            icon={Pencil}
                                                        />
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <ul className="space-y-3 md:hidden">
                            {customers.data.map((customer) => (
                                <li
                                    key={customer.id}
                                    className="rounded-lg border border-divider p-4"
                                >
                                    <div className="mb-3 flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-xs [overflow-wrap:anywhere] text-muted-foreground">
                                                {customer.customer_code ||
                                                    'Belum tersedia'}
                                            </p>
                                            <span className="mt-1 block font-semibold [overflow-wrap:anywhere]">
                                                {customer.name}
                                            </span>
                                        </div>
                                        <UsersRound
                                            aria-hidden="true"
                                            className="mt-1 size-5 shrink-0 text-muted-foreground"
                                        />
                                    </div>
                                    <dl className="grid grid-cols-2 gap-3 border-t border-divider pt-3 text-sm">
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Penanggung Jawab
                                            </dt>
                                            <dd className="mt-1">
                                                {customer.responsible_user
                                                    ?.name ??
                                                    'Belum ditentukan'}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-xs text-muted-foreground">
                                                Tanggal Dibuat
                                            </dt>
                                            <dd className="mt-1">
                                                {formatDate(
                                                    customer.created_at,
                                                )}
                                            </dd>
                                        </div>
                                    </dl>
                                    <div className="mt-3 flex justify-end gap-1 border-t border-divider pt-2">
                                        <TableRowAction
                                            href={customersRoutes.show.url(
                                                customer.id,
                                            )}
                                            label={`Lihat Customer ${customer.name}`}
                                            icon={Eye}
                                        />
                                        {customer.canUpdate && (
                                            <TableRowAction
                                                href={`${customersRoutes.show.url(customer.id)}?action=edit`}
                                                label={`Edit Customer ${customer.name}`}
                                                icon={Pencil}
                                            />
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </>
                ) : (
                    <div className="flex flex-col items-center px-4 py-12 text-center">
                        <UsersRound
                            aria-hidden="true"
                            className="mb-3 size-8 text-muted-foreground"
                        />
                        <p className="font-medium">Customer tidak ditemukan</p>
                        <p className="mt-1 max-w-md text-sm text-muted-foreground">
                            {emptyMessage}
                        </p>
                    </div>
                )}

                <Pagination page={customers} />
            </section>
        </div>
    );
}

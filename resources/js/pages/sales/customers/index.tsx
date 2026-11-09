import { Head, Link, router } from '@inertiajs/react';
import { Search, UsersRound } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { CustomerForm } from '@/components/customer-form';
import type { CustomerUserOption } from '@/components/customer-form';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
import customersRoutes from '@/routes/sales/customers';

type CustomerRow = {
    id: number;
    customer_code: string | null;
    name: string;
    responsible_user: { id: number; name: string } | null;
    created_at: string | null;
};

type Props = {
    customers: Paginated<CustomerRow>;
    filters: { search: string };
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
            { search: search.trim() || undefined },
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
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Manajemen Customer"
                    description="Kelola dan temukan perusahaan pelanggan TRUSTINDO AI."
                />
                {canCreate && (
                    <Button
                        type="button"
                        className="shrink-0"
                        onClick={() => setIsCreateOpen(true)}
                    >
                        Tambah Customer
                    </Button>
                )}
            </div>

            {canCreate && (
                <CustomerForm
                    mode="create"
                    responsibleUsers={responsibleUsers}
                    open={isCreateOpen}
                    onOpenChange={setIsCreateOpen}
                />
            )}

            <section className="panel min-w-0 p-4 sm:p-5">
                <form
                    className="mb-5 flex min-w-0 flex-col gap-3 sm:flex-row"
                    role="search"
                    onSubmit={submitSearch}
                >
                    <label className="relative min-w-0 flex-1">
                        <span className="sr-only">Cari Customer</span>
                        <Search
                            aria-hidden="true"
                            className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                        />
                        <input
                            aria-label="Cari berdasarkan nama atau kode Customer"
                            className="field w-full pl-10"
                            value={search}
                            placeholder="Cari nama atau kode Customer..."
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </label>
                    <div className="flex gap-2 sm:shrink-0">
                        <Button type="submit" className="flex-1 sm:flex-none">
                            Cari
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={resetSearch}
                        >
                            Reset
                        </Button>
                    </div>
                </form>

                {customers.data.length ? (
                    <>
                        <div className="hidden min-w-0 overflow-x-auto md:block">
                            <table className="w-full min-w-[680px] text-left text-sm">
                                <thead>
                                    <tr className="text-muted-foreground">
                                        <th className="px-3 py-3 font-medium">
                                            Kode Customer
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            Nama Perusahaan
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            Penanggung Jawab
                                        </th>
                                        <th className="px-3 py-3 font-medium">
                                            Tanggal Dibuat
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {customers.data.map((customer) => (
                                        <tr
                                            key={customer.id}
                                            className="border-t border-divider"
                                        >
                                            <td className="px-3 py-3 font-medium">
                                                {customer.customer_code ||
                                                    'Belum tersedia'}
                                            </td>
                                            <td className="px-3 py-3">
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={customersRoutes.show.url(
                                                        customer.id,
                                                    )}
                                                    prefetch="hover"
                                                >
                                                    {customer.name}
                                                </Link>
                                            </td>
                                            <td className="px-3 py-3 text-muted-foreground">
                                                {customer.responsible_user
                                                    ?.name ??
                                                    'Belum ditentukan'}
                                            </td>
                                            <td className="px-3 py-3 text-muted-foreground">
                                                {formatDate(
                                                    customer.created_at,
                                                )}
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
                                            <p className="text-xs text-muted-foreground">
                                                {customer.customer_code ||
                                                    'Belum tersedia'}
                                            </p>
                                            <Link
                                                className="mt-1 block font-semibold text-primary hover:underline"
                                                href={customersRoutes.show.url(
                                                    customer.id,
                                                )}
                                                prefetch="hover"
                                            >
                                                {customer.name}
                                            </Link>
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

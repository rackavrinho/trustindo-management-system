import { Head, Link, router } from '@inertiajs/react';
import { Eye, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { FilterSheet } from '@/components/filter-sheet';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type Supplier = {
    id: number;
    name: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    created_at: string;
};
type Props = {
    suppliers: Paginated<Supplier>;
    filters: { search: string; contact: string; view: 'active' | 'deleted' };
    canCreate: boolean;
};

export default function SuppliersIndex({
    suppliers,
    filters,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [contact, setContact] = useState(filters.contact);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/purchasing/suppliers',
            {
                search: search || undefined,
                contact: contact !== 'any' ? contact : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setContact('any');
        router.get(
            '/purchasing/suppliers',
            {},
            { preserveState: false, preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Supplier & Vendor" />
            <PageTitle
                title="Supplier & Vendor"
                description="Master data Supplier dan Vendor untuk kebutuhan Purchasing."
            />
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex justify-end gap-2 border-b border-divider pb-4">
                    <FilterSheet
                        title="Filter Supplier & Vendor"
                        description="Cari berdasarkan nama atau kontak."
                        onApply={submit}
                        onReset={reset}
                    >
                        <div className="space-y-4">
                            <label className="block">
                                <span className="label">Pencarian</span>
                                <input
                                    className="field w-full"
                                    aria-label="Cari Supplier atau Vendor"
                                    placeholder="Nama, kontak, email, telepon..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                <span className="label">Informasi kontak</span>
                                <select
                                    className="field w-full"
                                    value={contact}
                                    onChange={(event) =>
                                        setContact(event.target.value)
                                    }
                                >
                                    <option value="any">Semua</option>
                                    <option value="with">
                                        Memiliki kontak
                                    </option>
                                    <option value="without">
                                        Tanpa kontak
                                    </option>
                                </select>
                            </label>
                        </div>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/purchasing/suppliers/create">
                                <Plus aria-hidden="true" className="size-4" />
                                Tambah Supplier
                            </Link>
                        </Button>
                    )}
                </div>
                {suppliers.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Supplier & Vendor"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[720px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">
                                        Nama Supplier/Vendor
                                    </th>
                                    <th className="p-3">Kontak</th>
                                    <th className="p-3">Email</th>
                                    <th className="p-3">Telepon</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {suppliers.data.map((supplier) => (
                                    <tr
                                        key={supplier.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">{supplier.name}</td>
                                        <td className="p-3">
                                            {supplier.contact_person || '—'}
                                        </td>
                                        <td className="p-3">
                                            {supplier.email || '—'}
                                        </td>
                                        <td className="p-3">
                                            {supplier.phone || '—'}
                                        </td>
                                        <td className="p-3">
                                            <div className="flex items-center justify-end gap-1">
                                                {filters.view === 'active' && (
                                                    <TableRowAction
                                                        href={`/purchasing/suppliers/${supplier.id}`}
                                                        label={`Lihat supplier ${supplier.name}`}
                                                        icon={Eye}
                                                    />
                                                )}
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
                            filters.search || filters.contact !== 'any'
                                ? 'Tidak ditemukan'
                                : 'Belum ada Supplier & Vendor'
                        }
                        description={
                            filters.search || filters.contact !== 'any'
                                ? 'Tidak ada data yang cocok dengan filter.'
                                : 'Supplier dan Vendor yang terdaftar akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/purchasing/suppliers/create'
                                : undefined
                        }
                        createLabel="Tambah Supplier"
                    />
                )}
                <Pagination page={suppliers} />
            </section>
        </div>
    );
}

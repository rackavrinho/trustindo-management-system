import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type FleetUnit = {
    id: number;
    unit_code: string;
    license_plate: string;
    unit_name: string | null;
    created_at: string;
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    units: Paginated<FleetUnit>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canManageDeleted: boolean;
};

export default function FleetUnitsIndex({
    units,
    filters,
    canCreate,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/operational/fleet-units',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        router.get('/operational/fleet-units', {}, { replace: true });
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Unit Armada" />
            <PageTitle
                title="Unit"
                description="Master Unit Armada — functional draft; struktur field menunggu validasi mockup dan mitra."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/operational/fleet-units?view=active">
                            Aktif
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/operational/fleet-units?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel space-y-4 p-4 sm:p-5">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <form onSubmit={submit} className="flex min-w-0 gap-2">
                        <Input
                            aria-label="Cari Unit"
                            className="w-full sm:w-80"
                            placeholder="Kode, nomor polisi, atau nama unit"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            aria-label="Cari"
                        >
                            <Search className="size-4" />
                            Cari
                        </Button>
                        {filters.search && (
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={reset}
                            >
                                Reset
                            </Button>
                        )}
                    </form>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/operational/fleet-units/create">
                                <Plus aria-hidden="true" className="size-4" />
                                Tambah Unit
                            </Link>
                        </Button>
                    )}
                </div>
                {units.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Unit Armada"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[720px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Kode Unit</th>
                                    <th className="p-3">Nomor Polisi</th>
                                    <th className="p-3">Nama Unit</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {units.data.map((unit) => (
                                    <tr
                                        key={unit.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={`/operational/fleet-units/${unit.id}`}
                                                >
                                                    {unit.unit_code}
                                                </Link>
                                            ) : (
                                                unit.unit_code
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {unit.license_plate}
                                        </td>
                                        <td className="p-3">
                                            {unit.unit_name || '—'}
                                        </td>
                                        <td className="p-3">
                                            {(unit.canDelete ||
                                                unit.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="fleet-unit"
                                                    id={unit.id}
                                                    identifier={unit.unit_code}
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
                    <RecordEmpty
                        title={
                            filters.search
                                ? 'Unit tidak ditemukan'
                                : 'Belum ada Unit'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada Unit yang cocok dengan pencarian.'
                                : 'Unit yang dicatat oleh pengguna berwenang akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/operational/fleet-units/create'
                                : undefined
                        }
                        createLabel="Tambah Unit"
                    />
                )}
                <Pagination page={units} />
            </section>
        </div>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { BusinessDataLifecycleAction } from '@/components/business-data-lifecycle-action';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type Schedule = {
    id: number;
    schedule_reference: string;
    scheduled_at: string;
    customer: { id: number; customer_code: string | null; name: string };
    unit: {
        id: number;
        unit_code: string;
        license_plate: string;
        unit_name: string | null;
    };
    driver_name: string;
    route_description: string;
    status: 'draft';
    canDelete: boolean;
    canRestore: boolean;
};
type Props = {
    schedules: Paginated<Schedule>;
    filters: { search: string; view: 'active' | 'deleted' };
    canCreate: boolean;
    canManageDeleted: boolean;
};

function formatScheduledAt(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export default function OperationalSchedulesIndex({
    schedules,
    filters,
    canCreate,
    canManageDeleted,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/operational/schedules',
            { search: search || undefined, view: filters.view },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        router.get('/operational/schedules', {}, { replace: true });
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Schedule Armada" />
            <PageTitle
                title="Schedule"
                description="Draft jadwal operasional armada. Draft belum menyatakan unit telah diberangkatkan atau pekerjaan telah selesai."
            />
            {canManageDeleted && (
                <div className="flex gap-2">
                    <Button
                        asChild
                        variant={
                            filters.view === 'active' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/operational/schedules?view=active">
                            Aktif
                        </Link>
                    </Button>
                    <Button
                        asChild
                        variant={
                            filters.view === 'deleted' ? 'default' : 'outline'
                        }
                    >
                        <Link href="/operational/schedules?view=deleted">
                            Terhapus
                        </Link>
                    </Button>
                </div>
            )}
            <section className="panel space-y-4 p-4 sm:p-5">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <form onSubmit={submit} className="flex min-w-0 gap-2">
                        <Input
                            aria-label="Cari Schedule"
                            className="w-full sm:w-80"
                            placeholder="No. Schedule, Customer, Unit, Driver, rute"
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
                            <Link href="/operational/schedules/create">
                                <Plus aria-hidden="true" className="size-4" />
                                Tambah Schedule
                            </Link>
                        </Button>
                    )}
                </div>
                {schedules.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Schedule"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[1100px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">No. Schedule</th>
                                    <th className="p-3">Tanggal/Jam</th>
                                    <th className="p-3">Customer</th>
                                    <th className="p-3">Unit</th>
                                    <th className="p-3">Driver</th>
                                    <th className="p-3">Rute</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {schedules.data.map((schedule) => (
                                    <tr
                                        key={schedule.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {filters.view === 'active' ? (
                                                <Link
                                                    className="font-semibold text-primary hover:underline"
                                                    href={`/operational/schedules/${schedule.id}`}
                                                >
                                                    {
                                                        schedule.schedule_reference
                                                    }
                                                </Link>
                                            ) : (
                                                <span className="font-semibold">
                                                    {
                                                        schedule.schedule_reference
                                                    }
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            {formatScheduledAt(
                                                schedule.scheduled_at,
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="block">
                                                {schedule.customer.name}
                                            </span>
                                            {schedule.customer
                                                .customer_code && (
                                                <span className="text-xs text-muted-foreground">
                                                    {
                                                        schedule.customer
                                                            .customer_code
                                                    }
                                                </span>
                                            )}
                                        </td>
                                        <td className="p-3">
                                            <span className="block">
                                                {schedule.unit.unit_code}
                                            </span>
                                            <span className="text-xs text-muted-foreground">
                                                {schedule.unit.license_plate}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {schedule.driver_name}
                                        </td>
                                        <td className="max-w-xs p-3 whitespace-normal">
                                            {schedule.route_description}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium">
                                                Draft
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {(schedule.canDelete ||
                                                schedule.canRestore) && (
                                                <BusinessDataLifecycleAction
                                                    type="schedule"
                                                    id={schedule.id}
                                                    identifier={
                                                        schedule.schedule_reference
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
                    <RecordEmpty
                        title={
                            filters.search
                                ? 'Schedule tidak ditemukan'
                                : 'Belum ada Schedule'
                        }
                        description={
                            filters.search
                                ? 'Tidak ada draft Schedule yang cocok dengan pencarian.'
                                : 'Draft Schedule yang dicatat pengguna berwenang akan muncul di sini.'
                        }
                        createHref={
                            canCreate
                                ? '/operational/schedules/create'
                                : undefined
                        }
                        createLabel="Tambah Schedule"
                    />
                )}
                <Pagination page={schedules} />
            </section>
        </div>
    );
}

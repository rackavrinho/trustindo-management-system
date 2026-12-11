import { Head, router } from '@inertiajs/react';
import { BusFront, CheckCircle2, Search, Truck } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type Unit = {
    id: number;
    unit_code: string;
    license_plate: string;
    unit_name: string | null;
};
type MonitoringSchedule = {
    id: number;
    schedule_reference: string;
    scheduled_at: string;
    unit_code: string;
    license_plate: string;
    unit_name: string | null;
    customer_name: string;
    driver_name: string;
    route_description: string;
    status: string;
    delivery_notes: {
        reference: string;
        delivery_date: string;
        driver_name: string | null;
        status: string;
    }[];
};
type Props = {
    metrics: {
        total_units: number;
        scheduled_units: number;
        unscheduled_units: number;
        schedule_count: number;
        delivery_note_count: number;
    };
    units: Unit[];
    schedules: Paginated<MonitoringSchedule>;
    filters: { search: string; unit_id: string };
};

function formatDateTime(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
function MetricCard({
    label,
    value,
    hint,
    icon: Icon,
}: {
    label: string;
    value: number;
    hint: string;
    icon: typeof Truck;
}) {
    return (
        <section className="panel flex min-w-0 items-start gap-4 p-4 sm:p-5">
            <span className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                <Icon aria-hidden="true" className="size-5" />
            </span>
            <div className="min-w-0">
                <p className="text-sm text-muted-foreground">{label}</p>
                <p className="mt-1 text-2xl font-semibold tracking-tight">
                    {value}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
            </div>
        </section>
    );
}
export default function FleetMonitoringIndex({
    metrics,
    units,
    schedules,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [unitId, setUnitId] = useState(filters.unit_id);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/operational/fleet-monitoring',
            { search: search || undefined, unit_id: unitId || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setUnitId('');
        router.get('/operational/fleet-monitoring', {}, { replace: true });
    };
    const cards = [
        {
            label: 'Total Unit',
            value: metrics.total_units,
            hint: 'Jumlah master Unit terdaftar',
            icon: Truck,
        },
        {
            label: 'Unit Terjadwal',
            value: metrics.scheduled_units,
            hint: 'Unit yang tercantum pada Schedule',
            icon: BusFront,
        },
        {
            label: 'Belum Ada Schedule',
            value: metrics.unscheduled_units,
            hint: 'Bukan indikator ketersediaan fisik',
            icon: Truck,
        },
        {
            label: 'Surat Jalan',
            value: metrics.delivery_note_count,
            hint: 'Terkait Schedule operasional',
            icon: CheckCircle2,
        },
    ];
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Monitoring Armada" />
            <PageTitle
                title="Monitoring Armada"
                description="Ringkasan unit, jadwal, dan Surat Jalan dari data operasional internal."
            />
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {cards.map((card) => (
                    <MetricCard key={card.label} {...card} />
                ))}
            </div>
            <section className="panel space-y-4 p-4 sm:p-5">
                <div>
                    <h2 className="text-base font-semibold">
                        Jadwal dan Aktivitas Operasional
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Aktivitas bersumber dari Schedule dan Surat Jalan yang
                        tercatat. Schedule tidak membuktikan keberadaan fisik
                        atau perjalanan aktual.
                    </p>
                </div>
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-2 sm:flex-row sm:items-center"
                >
                    <Input
                        aria-label="Cari ringkasan Schedule"
                        className="w-full sm:max-w-sm"
                        placeholder="No. Schedule, rute, Driver, Customer"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <select
                        aria-label="Filter Unit"
                        className="field w-full sm:max-w-xs"
                        value={unitId}
                        onChange={(event) => setUnitId(event.target.value)}
                    >
                        <option value="">Semua Unit</option>
                        {units.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                                {unit.unit_code} — {unit.license_plate}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="outline">
                        <Search aria-hidden="true" className="size-4" />
                        Terapkan
                    </Button>
                    {(filters.search || filters.unit_id) && (
                        <Button type="button" variant="ghost" onClick={reset}>
                            Reset
                        </Button>
                    )}
                </form>
                {schedules.data.length > 0 ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Jadwal dan aktivitas armada"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[1050px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Unit / Jadwal</th>
                                    <th className="p-3">Rute / Customer</th>
                                    <th className="p-3">Pengemudi</th>
                                    <th className="p-3">Status Jadwal</th>
                                    <th className="p-3">
                                        Aktivitas Surat Jalan
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {schedules.data.map((schedule) => (
                                    <tr
                                        key={schedule.id}
                                        className="border-t border-divider align-top"
                                    >
                                        <td className="p-3">
                                            <span className="block font-medium">
                                                {schedule.unit_code} ·{' '}
                                                {schedule.license_plate}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {schedule.unit_name || ''}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {schedule.schedule_reference} ·{' '}
                                                {formatDateTime(
                                                    schedule.scheduled_at,
                                                )}
                                            </span>
                                        </td>
                                        <td className="max-w-xs p-3 whitespace-normal">
                                            <span className="block">
                                                {schedule.route_description}
                                            </span>
                                            <span className="mt-1 block text-xs text-muted-foreground">
                                                Customer:{' '}
                                                {schedule.customer_name}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {schedule.driver_name}
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium">
                                                {schedule.status === 'draft'
                                                    ? 'Draft'
                                                    : schedule.status}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {schedule.delivery_notes.length ? (
                                                <ul className="space-y-1">
                                                    {schedule.delivery_notes.map(
                                                        (note) => (
                                                            <li
                                                                key={
                                                                    note.reference
                                                                }
                                                            >
                                                                {note.reference}{' '}
                                                                · {note.status}{' '}
                                                                ·{' '}
                                                                {
                                                                    note.delivery_date
                                                                }
                                                                {note.driver_name
                                                                    ? ` · ${note.driver_name}`
                                                                    : ''}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    Belum ada Surat Jalan
                                                </span>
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
                            filters.search || filters.unit_id
                                ? 'Schedule tidak ditemukan'
                                : 'Belum ada Schedule'
                        }
                        description={
                            filters.search || filters.unit_id
                                ? 'Tidak ada Schedule yang cocok dengan filter.'
                                : 'Schedule operasional akan muncul di sini.'
                        }
                    />
                )}
                <Pagination page={schedules} />
            </section>
        </div>
    );
}

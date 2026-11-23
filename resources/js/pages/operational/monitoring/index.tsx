import { Head, router } from '@inertiajs/react';
import {
    Activity,
    BusFront,
    CheckCircle2,
    CircleHelp,
    MapPinOff,
    Search,
    Truck,
} from 'lucide-react';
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
    unit_name: string | null;
    customer_name: string;
    driver_name: string;
    route_description: string;
    status: 'draft';
    attended_at: null;
    departed_at: null;
    arrived_at: null;
    completed_at: null;
};
type Props = {
    metrics: {
        total_units: number;
        moving: null;
        stopped: null;
        completed_jobs: null;
    };
    units: Unit[];
    schedules: Paginated<MonitoringSchedule>;
    filters: { search: string; unit_id: string };
    cartrack: { connected: false; message: string };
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
    value: number | null;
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
                    {value === null ? '—' : value}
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
    cartrack,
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
            label: 'Berjalan',
            value: metrics.moving,
            hint: 'Data telematika belum tersedia',
            icon: Activity,
        },
        {
            label: 'Berhenti',
            value: metrics.stopped,
            hint: 'Data telematika belum tersedia',
            icon: BusFront,
        },
        {
            label: 'Job Selesai',
            value: metrics.completed_jobs,
            hint: 'Belum ada sumber status job otoritatif',
            icon: CheckCircle2,
        },
    ];

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Monitoring Armada" />
            <PageTitle
                title="Monitoring Armada"
                description="Ringkasan master Unit dan Schedule draft. Status perjalanan dan telematika belum tersedia."
            />

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {cards.map((card) => (
                    <MetricCard key={card.label} {...card} />
                ))}
            </div>

            <section className="panel space-y-4 p-4 sm:p-5">
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 className="text-base font-semibold">
                            Peta Posisi Armada
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Peta belum menampilkan posisi kendaraan.
                        </p>
                    </div>
                    <span className="inline-flex w-fit items-center gap-2 rounded-full border border-border px-3 py-1.5 text-xs text-muted-foreground">
                        <CircleHelp aria-hidden="true" className="size-4" />
                        {cartrack.message}
                    </span>
                </div>
                <div
                    role="status"
                    aria-label="Peta posisi armada belum tersedia"
                    className="flex min-h-52 flex-col items-center justify-center rounded-xl border border-dashed border-border bg-muted/30 p-6 text-center"
                >
                    <MapPinOff
                        aria-hidden="true"
                        className="mb-3 size-8 text-muted-foreground"
                    />
                    <p className="font-medium">Data posisi belum tersedia</p>
                    <p className="mt-1 max-w-lg text-sm text-muted-foreground">
                        Integrasi Cartrack belum terhubung. Tidak ada marker,
                        lokasi, kecepatan, atau status LIVE yang ditampilkan.
                    </p>
                </div>
            </section>

            <section className="panel space-y-4 p-4 sm:p-5">
                <div>
                    <h2 className="text-base font-semibold">Summary Job</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Data berasal dari Schedule berstatus Draft; bukan bukti
                        unit hadir, berangkat, tiba, atau selesai.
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
                        aria-label="Summary Job Armada"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[1150px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">No Unit</th>
                                    <th className="p-3">Rute / Customer</th>
                                    <th className="p-3">Driver</th>
                                    <th className="p-3">Hadir</th>
                                    <th className="p-3">Berangkat</th>
                                    <th className="p-3">Tiba</th>
                                    <th className="p-3">Selesai</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Aksi</th>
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
                                                {schedule.unit_code}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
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
                                        <td className="p-3 text-muted-foreground">
                                            Belum tersedia
                                        </td>
                                        <td className="p-3 text-muted-foreground">
                                            Belum tersedia
                                        </td>
                                        <td className="p-3 text-muted-foreground">
                                            Belum tersedia
                                        </td>
                                        <td className="p-3 text-muted-foreground">
                                            Belum tersedia
                                        </td>
                                        <td className="p-3">
                                            <span className="rounded-full bg-muted px-2.5 py-1 text-xs font-medium">
                                                Draft
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            <details className="max-w-56">
                                                <summary className="cursor-pointer font-medium text-primary">
                                                    Detail
                                                </summary>
                                                <div className="mt-2 space-y-1 text-xs text-muted-foreground">
                                                    <p>
                                                        No. Schedule:{' '}
                                                        {
                                                            schedule.schedule_reference
                                                        }
                                                    </p>
                                                    <p>
                                                        Tanggal/Jam:{' '}
                                                        {formatDateTime(
                                                            schedule.scheduled_at,
                                                        )}
                                                    </p>
                                                    <p>
                                                        Unit:{' '}
                                                        {schedule.unit_code}
                                                        {schedule.unit_name
                                                            ? ` — ${schedule.unit_name}`
                                                            : ''}
                                                    </p>
                                                    <p>Status: Draft</p>
                                                </div>
                                            </details>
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
                                : 'Belum ada Schedule Draft'
                        }
                        description={
                            filters.search || filters.unit_id
                                ? 'Tidak ada Schedule Draft yang cocok dengan filter.'
                                : 'Schedule berstatus Draft akan muncul di sini. Status perjalanan belum tersedia.'
                        }
                    />
                )}
                <Pagination page={schedules} />
            </section>
        </div>
    );
}

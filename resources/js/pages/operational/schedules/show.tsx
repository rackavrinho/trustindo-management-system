import { Head, Link } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';

type Schedule = {
    id: number;
    schedule_reference: string;
    scheduled_at: string;
    customer: { customer_code: string | null; name: string };
    unit: {
        unit_code: string;
        license_plate: string;
        unit_name: string | null;
    };
    driver_name: string;
    route_description: string;
    status: 'draft';
    created_by: string | null;
    created_at: string;
};

function formatScheduledAt(value: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'full',
        timeStyle: 'short',
    }).format(new Date(value));
}

export default function OperationalScheduleShow({
    schedule,
}: {
    schedule: Schedule;
}) {
    const rows = [
        ['No. Schedule', schedule.schedule_reference],
        ['Tanggal/Jam', formatScheduledAt(schedule.scheduled_at)],
        [
            'Customer',
            `${schedule.customer.customer_code ? `${schedule.customer.customer_code} — ` : ''}${schedule.customer.name}`,
        ],
        [
            'Unit',
            `${schedule.unit.unit_code} — ${schedule.unit.license_plate}${schedule.unit.unit_name ? ` — ${schedule.unit.unit_name}` : ''}`,
        ],
        ['Driver', schedule.driver_name],
        ['Rute', schedule.route_description],
        ['Status', 'Draft'],
        ['Dicatat oleh', schedule.created_by],
        ['Tanggal pencatatan', formatScheduledAt(schedule.created_at)],
    ] as const;

    return (
        <div className="space-y-6">
            <Head title={`${schedule.schedule_reference} · Schedule`} />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={schedule.schedule_reference}
                    description="Draft Schedule; belum menyatakan armada telah berangkat atau pekerjaan selesai."
                />
                <Button asChild variant="outline">
                    <Link href="/operational/schedules">Kembali</Link>
                </Button>
            </div>
            <section className="panel divide-y divide-divider">
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="grid gap-1 p-4 sm:grid-cols-[220px_1fr] sm:gap-4"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value || '—'}</dd>
                    </div>
                ))}
            </section>
        </div>
    );
}

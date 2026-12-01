import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

type DeliveryNote = {
    id: number;
    delivery_uuid: string;
    delivery_date: string;
    status: string;
    customer: { customer_code: string | null; name: string } | null;
    origin_address: string;
    destination_address: string;
    vehicle_details: string | null;
    driver_name: string | null;
    recipient_name: string | null;
    notes: string | null;
    schedule: {
        id: number;
        schedule_reference: string;
        scheduled_at: string;
        driver_name: string;
        route_description: string;
        quotation_id: number | null;
        unit: { unit_code: string; license_plate: string } | null;
        quotation: { quotation_uuid: string; title: string | null } | null;
    };
};

export default function OperationalDeliveryNoteShow({
    deliveryNote: note,
}: {
    deliveryNote: DeliveryNote;
}) {
    const rows = [
        ['No. Surat Jalan', note.delivery_uuid],
        [
            'Tanggal',
            new Date(`${note.delivery_date}T00:00:00`).toLocaleDateString(
                'id-ID',
            ),
        ],
        [
            'Customer',
            `${note.customer?.customer_code ? `${note.customer.customer_code} — ` : ''}${note.customer?.name ?? '—'}`,
        ],
        ['Kendaraan aktual', note.vehicle_details ?? '—'],
        ['Driver aktual', note.driver_name ?? '—'],
        ['Penerima', note.recipient_name ?? '—'],
        ['Asal', note.origin_address],
        ['Tujuan', note.destination_address],
        ['Status', note.status],
        ['Catatan', note.notes ?? '—'],
    ] as const;

    return (
        <div className="space-y-6">
            <Head title="Detail Surat Jalan Customer" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Surat Jalan Customer"
                    description={note.delivery_uuid}
                />
                <Button asChild variant="outline">
                    <Link href={`/operational/schedules/${note.schedule.id}`}>
                        Kembali ke Schedule
                    </Link>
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
            <section className="panel space-y-2 p-5">
                <h2 className="font-semibold">Schedule sumber</h2>
                <p>
                    {note.schedule.schedule_reference} ·{' '}
                    {new Date(note.schedule.scheduled_at).toLocaleString(
                        'id-ID',
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {note.schedule.route_description} ·{' '}
                    {note.schedule.unit?.license_plate ?? '—'} ·{' '}
                    {note.schedule.driver_name}
                </p>
                {note.schedule.quotation && (
                    <p className="text-sm text-muted-foreground">
                        Quotation Trucking:{' '}
                        {note.schedule.quotation.quotation_uuid}
                        {note.schedule.quotation.title
                            ? ` — ${note.schedule.quotation.title}`
                            : ''}
                    </p>
                )}
                <p className="text-xs text-muted-foreground">
                    Referensi ini tidak menyatakan Schedule selesai atau
                    Quotation berubah.
                </p>
            </section>
        </div>
    );
}

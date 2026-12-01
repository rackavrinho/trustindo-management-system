import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Errors, Field, PageTitle } from '@/components/workspace';

type ScheduleReference = {
    id: number;
    schedule_reference: string;
    scheduled_at: string;
    customer_id: number;
    customer_code: string | null;
    customer_name: string | null;
    unit: string | null;
    driver_name: string;
    route_description: string;
    quotation: { quotation_uuid: string; title: string | null } | null;
};

export default function OperationalDeliveryNoteCreate({
    schedules,
    selectedScheduleId,
    today,
}: {
    schedules: ScheduleReference[];
    selectedScheduleId: number | null;
    today: string;
}) {
    const initialSchedule = schedules.find(
        (schedule) => schedule.id === selectedScheduleId,
    );
    const form = useForm({
        operational_schedule_id: initialSchedule
            ? String(initialSchedule.id)
            : '',
        customer_id: initialSchedule ? String(initialSchedule.customer_id) : '',
        delivery_date: today,
        origin_address: '',
        destination_address: '',
        vehicle_details: '',
        driver_name: '',
        recipient_name: '',
        notes: '',
    });
    const selected = schedules.find(
        (schedule) => String(schedule.id) === form.data.operational_schedule_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/operational/delivery-notes', { preserveScroll: true });
    };

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head title="Catat Surat Jalan Customer" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Surat Jalan Customer"
                    description="Catatan terpisah dari Schedule. Pencatatan ini tidak mengubah status Schedule atau Quotation."
                />
                <Button asChild variant="outline">
                    <Link href="/operational/schedules">
                        Kembali ke Schedule
                    </Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Errors errors={form.errors} />
                <Field
                    label="Schedule sumber *"
                    error={form.errors.operational_schedule_id}
                >
                    <select
                        required
                        className="field w-full"
                        value={form.data.operational_schedule_id}
                        onChange={(event) => {
                            const schedule = schedules.find(
                                (item) =>
                                    String(item.id) === event.target.value,
                            );
                            form.setData({
                                ...form.data,
                                operational_schedule_id: event.target.value,
                                customer_id: schedule
                                    ? String(schedule.customer_id)
                                    : '',
                            });
                        }}
                    >
                        <option value="">Pilih Schedule</option>
                        {schedules.map((schedule) => (
                            <option key={schedule.id} value={schedule.id}>
                                {schedule.schedule_reference} ·{' '}
                                {schedule.customer_name ?? 'Customer'} ·{' '}
                                {new Date(schedule.scheduled_at).toLocaleString(
                                    'id-ID',
                                )}
                            </option>
                        ))}
                    </select>
                    {schedules.length === 0 && (
                        <span className="text-xs text-muted-foreground">
                            Tidak ada Schedule dalam scope Operational yang
                            dapat dipilih.
                        </span>
                    )}
                </Field>
                <Field label="Customer">
                    <Input
                        readOnly
                        value={
                            selected
                                ? `${selected.customer_code ? `${selected.customer_code} — ` : ''}${selected.customer_name ?? ''}`
                                : ''
                        }
                    />
                </Field>
                {selected && (
                    <div className="rounded-md border border-divider p-3 text-sm">
                        <p className="font-medium">Ringkasan Schedule</p>
                        <p className="mt-1 text-muted-foreground">
                            Rute: {selected.route_description} · Rencana
                            kendaraan: {selected.unit ?? '—'} · Driver:{' '}
                            {selected.driver_name}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Nilai Schedule ditampilkan sebagai informasi
                            rencana; data perjalanan di bawah dicatat
                            tersendiri.
                        </p>
                        {selected.quotation && (
                            <p className="mt-1 text-xs text-muted-foreground">
                                Quotation Trucking:{' '}
                                {selected.quotation.quotation_uuid}
                                {selected.quotation.title
                                    ? ` — ${selected.quotation.title}`
                                    : ''}
                            </p>
                        )}
                    </div>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Tanggal Surat Jalan *"
                        error={form.errors.delivery_date}
                    >
                        <Input
                            required
                            type="date"
                            value={form.data.delivery_date}
                            onChange={(event) =>
                                form.setData(
                                    'delivery_date',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Kendaraan aktual"
                        error={form.errors.vehicle_details}
                    >
                        <Input
                            maxLength={160}
                            value={form.data.vehicle_details}
                            onChange={(event) =>
                                form.setData(
                                    'vehicle_details',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Driver aktual"
                        error={form.errors.driver_name}
                    >
                        <Input
                            maxLength={160}
                            value={form.data.driver_name}
                            onChange={(event) =>
                                form.setData('driver_name', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Penerima" error={form.errors.recipient_name}>
                        <Input
                            maxLength={160}
                            value={form.data.recipient_name}
                            onChange={(event) =>
                                form.setData(
                                    'recipient_name',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>
                <Field label="Asal *" error={form.errors.origin_address}>
                    <textarea
                        required
                        maxLength={2000}
                        className="field min-h-20 w-full"
                        value={form.data.origin_address}
                        onChange={(event) =>
                            form.setData('origin_address', event.target.value)
                        }
                    />
                </Field>
                <Field label="Tujuan *" error={form.errors.destination_address}>
                    <textarea
                        required
                        maxLength={2000}
                        className="field min-h-20 w-full"
                        value={form.data.destination_address}
                        onChange={(event) =>
                            form.setData(
                                'destination_address',
                                event.target.value,
                            )
                        }
                    />
                </Field>
                <Field label="Catatan" error={form.errors.notes}>
                    <textarea
                        maxLength={4000}
                        className="field min-h-20 w-full"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing || schedules.length === 0}
                    >
                        {form.processing ? 'Menyimpan…' : 'Simpan Surat Jalan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageTitle } from '@/components/workspace';

type CustomerReference = {
    id: number;
    customer_code: string | null;
    name: string;
};
type UnitReference = {
    id: number;
    unit_code: string;
    license_plate: string;
    unit_name: string | null;
};
type QuotationReference = {
    id: number;
    quotation_uuid: string;
    customer_id: number;
    title: string | null;
};

export default function OperationalScheduleCreate({
    customers,
    units,
    quotations,
    canReferenceQuotation,
    timezone,
}: {
    customers: CustomerReference[];
    units: UnitReference[];
    quotations: QuotationReference[];
    canReferenceQuotation: boolean;
    timezone: string;
}) {
    const form = useForm({
        scheduled_at: '',
        customer_id: '',
        quotation_id: '',
        fleet_unit_id: '',
        driver_name: '',
        route_description: '',
    });
    const browserTimezone =
        Intl.DateTimeFormat().resolvedOptions().timeZone || timezone;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const scheduledAt = new Date(form.data.scheduled_at);
        if (Number.isNaN(scheduledAt.getTime())) {
            form.setError('scheduled_at', 'Tanggal dan jam wajib diisi.');
            return;
        }
        form.transform((data) => ({
            ...data,
            scheduled_at: scheduledAt.toISOString(),
        }));
        form.post('/operational/schedules');
    };

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head title="Tambah Schedule" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Tambah Schedule"
                    description="Catat sebagai draft. Informasi Driver dan rute masih provisional."
                />
                <Button asChild variant="outline">
                    <Link href="/operational/schedules">
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Field
                    label={`Tanggal/Jam (${browserTimezone}) *`}
                    error={form.errors.scheduled_at}
                >
                    <Input
                        required
                        type="datetime-local"
                        step={60}
                        value={form.data.scheduled_at}
                        onChange={(event) =>
                            form.setData('scheduled_at', event.target.value)
                        }
                    />
                </Field>
                <Field label="Customer *" error={form.errors.customer_id}>
                    <select
                        required
                        className="field w-full"
                        value={form.data.customer_id}
                        onChange={(event) => {
                            form.setData('customer_id', event.target.value);
                            form.setData('quotation_id', '');
                        }}
                    >
                        <option value="">Pilih Customer</option>
                        {customers.map((customer) => (
                            <option key={customer.id} value={customer.id}>
                                {customer.customer_code
                                    ? `${customer.customer_code} — `
                                    : ''}
                                {customer.name}
                            </option>
                        ))}
                    </select>
                </Field>
                {customers.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Belum ada Customer yang tersedia sebagai referensi
                        Schedule.
                    </p>
                )}
                {canReferenceQuotation && (
                    <Field
                        label="Quotation Trucking released (opsional)"
                        error={form.errors.quotation_id}
                    >
                        <select
                            className="field w-full"
                            value={form.data.quotation_id}
                            onChange={(event) =>
                                form.setData('quotation_id', event.target.value)
                            }
                        >
                            <option value="">Tanpa referensi Quotation</option>
                            {quotations
                                .filter(
                                    (quotation) =>
                                        String(quotation.customer_id) ===
                                        form.data.customer_id,
                                )
                                .map((quotation) => (
                                    <option
                                        key={quotation.id}
                                        value={quotation.id}
                                    >
                                        {quotation.quotation_uuid}
                                        {quotation.title
                                            ? ` — ${quotation.title}`
                                            : ''}
                                    </option>
                                ))}
                        </select>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Hanya Quotation Trucking released yang tersedia.
                            Referensi tidak membuat Schedule otomatis dan tidak
                            mengubah Quotation.
                        </p>
                    </Field>
                )}
                <Field label="Unit *" error={form.errors.fleet_unit_id}>
                    <select
                        required
                        className="field w-full"
                        value={form.data.fleet_unit_id}
                        onChange={(event) =>
                            form.setData('fleet_unit_id', event.target.value)
                        }
                    >
                        <option value="">Pilih Unit</option>
                        {units.map((unit) => (
                            <option key={unit.id} value={unit.id}>
                                {unit.unit_code} — {unit.license_plate}
                                {unit.unit_name ? ` — ${unit.unit_name}` : ''}
                            </option>
                        ))}
                    </select>
                </Field>
                {units.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        Belum ada Unit yang dapat diakses. Pastikan Unit telah
                        dicatat dan permission view tersedia.
                    </p>
                )}
                <Field label="Driver *" error={form.errors.driver_name}>
                    <Input
                        required
                        maxLength={160}
                        value={form.data.driver_name}
                        onChange={(event) =>
                            form.setData('driver_name', event.target.value)
                        }
                    />
                </Field>
                <Field label="Rute *" error={form.errors.route_description}>
                    <textarea
                        required
                        className="field min-h-28 w-full"
                        maxLength={2000}
                        value={form.data.route_description}
                        onChange={(event) =>
                            form.setData(
                                'route_description',
                                event.target.value,
                            )
                        }
                    />
                </Field>
                <p className="text-sm text-muted-foreground">
                    Status awal Draft. Pencatatan ini bukan bukti dispatch,
                    perjalanan, kedatangan, atau penyelesaian pekerjaan.
                </p>
                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            customers.length === 0 ||
                            units.length === 0
                        }
                    >
                        {form.processing
                            ? 'Menyimpan…'
                            : 'Simpan Draft Schedule'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

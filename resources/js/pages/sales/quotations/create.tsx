import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { formatMoney } from '@/lib/sales-format';

type Source = {
    id: number;
    calculation_uuid: string;
    customer_id: number;
    customer: string;
    currency: string;
    total_amount: string;
    transaction_name?: string;
};
type Department = { id: number; name: string; code: string };
type Props = {
    truckingSources: Source[];
    tradingSources: Source[];
    departmentOwnership: {
        enabled: boolean;
        actorDepartmentLocked: boolean;
        departments: Department[];
    };
};

export default function QuotationCreate({
    truckingSources,
    tradingSources,
    departmentOwnership,
}: Props) {
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1] ?? '');
    const initialType =
        query.get('source_type') === 'trading' ? 'trading' : 'trucking';
    const initialId = query.get('source_id') ?? '';
    const initialSource = [
        ...(initialType === 'trucking' ? truckingSources : tradingSources),
    ].find((source) => String(source.id) === initialId);
    const form = useForm({
        source_type: initialType,
        source_id: initialSource ? String(initialSource.id) : '',
        customer_id: initialSource ? String(initialSource.customer_id) : '',
        title: '',
        ...(departmentOwnership.enabled &&
        !departmentOwnership.actorDepartmentLocked
            ? {
                  department_id: String(
                      departmentOwnership.departments[0]?.id ?? '',
                  ),
              }
            : {}),
    });
    const sources =
        form.data.source_type === 'trucking' ? truckingSources : tradingSources;
    const selected = sources.find(
        (source) => String(source.id) === form.data.source_id,
    );
    const changeType = (source_type: string) =>
        form.setData({
            ...form.data,
            source_type,
            source_id: '',
            customer_id: '',
        });
    const chooseSource = (id: string) => {
        const source = sources.find((item) => String(item.id) === id);
        form.setData({
            ...form.data,
            source_id: id,
            customer_id: source ? String(source.customer_id) : '',
        });
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/quotations', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Buat Draft Quotation" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Buat Draft Quotation"
                    description="Pilih kalkulasi tersimpan yang dapat Anda akses. Harga dan Customer disalin oleh backend dari snapshot sumber."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/quotations">Kembali</Link>
                </Button>
            </div>
            <form className="panel max-w-3xl space-y-5 p-5" onSubmit={submit}>
                <Errors errors={form.errors} />
                <Field label="Sumber kalkulasi" error={form.errors.source_type}>
                    <select
                        className="field w-full"
                        value={form.data.source_type}
                        onChange={(event) => changeType(event.target.value)}
                    >
                        <option value="trucking">Trucking</option>
                        <option value="trading">Trading</option>
                    </select>
                </Field>
                {departmentOwnership.enabled && (
                    <Field
                        label="Department pemilik dokumen"
                        error={form.errors.department_id}
                    >
                        {departmentOwnership.actorDepartmentLocked ? (
                            <div
                                className="field w-full bg-muted/40"
                                aria-readonly="true"
                            >
                                {departmentOwnership.departments[0]?.name ??
                                    'Department Sales akun tidak valid'}
                            </div>
                        ) : (
                            <select
                                required
                                className="field w-full"
                                value={form.data.department_id ?? ''}
                                onChange={(event) =>
                                    form.setData(
                                        'department_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">Pilih Department</option>
                                {departmentOwnership.departments.map(
                                    (department) => (
                                        <option
                                            key={department.id}
                                            value={department.id}
                                        >
                                            {department.name}
                                        </option>
                                    ),
                                )}
                            </select>
                        )}
                        <span className="mt-1 block text-xs text-muted-foreground">
                            Department tersimpan sebagai ownership dokumen dan
                            tidak mengikuti perubahan Department pembuat.
                        </span>
                    </Field>
                )}
                <Field label="Snapshot kalkulasi" error={form.errors.source_id}>
                    <select
                        required
                        className="field w-full"
                        value={form.data.source_id}
                        onChange={(event) => chooseSource(event.target.value)}
                    >
                        <option value="">Pilih kalkulasi</option>
                        {sources.map((source) => (
                            <option key={source.id} value={source.id}>
                                {source.calculation_uuid.slice(0, 8)} ·{' '}
                                {source.customer} ·{' '}
                                {formatMoney(
                                    source.total_amount,
                                    source.currency,
                                )}
                            </option>
                        ))}
                    </select>
                    {!sources.length && (
                        <span className="mt-1 block text-xs text-muted-foreground">
                            Tidak ada sumber yang dapat dipilih dengan akses
                            Anda.
                        </span>
                    )}
                </Field>
                <Field label="Customer" error={form.errors.customer_id}>
                    <input
                        readOnly
                        className="field w-full"
                        value={selected?.customer ?? ''}
                        placeholder="Customer mengikuti kalkulasi sumber"
                    />
                </Field>
                <Field
                    label="Judul quotation (opsional)"
                    error={form.errors.title}
                >
                    <input
                        maxLength={200}
                        className="field w-full"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                        placeholder={
                            selected
                                ? (selected.transaction_name ??
                                  `Penawaran ${selected.customer}`)
                                : 'Contoh: Penawaran jasa trucking'
                        }
                    />
                </Field>
                {selected && (
                    <div className="rounded-lg border border-divider p-4">
                        <p className="text-sm text-muted-foreground">
                            Harga snapshot sumber · {selected.currency}
                        </p>
                        <p className="mt-1 text-xl font-semibold">
                            {formatMoney(
                                selected.total_amount,
                                selected.currency,
                            )}
                        </p>
                        <p className="mt-2 text-xs text-muted-foreground">
                            Nilai ini akan dipakai apa adanya. Form ini tidak
                            menghitung ulang markup.
                        </p>
                    </div>
                )}
                <div className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Status awal Draft. Approval, nomor resmi, PDF, dan
                    pengiriman quotation belum tersedia.
                </div>
                <div className="flex justify-end">
                    <Button
                        type="submit"
                        disabled={form.processing || !selected}
                    >
                        Simpan Draft Quotation
                    </Button>
                </div>
            </form>
        </div>
    );
}

import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type EmployeeOption = {
    id: number;
    employee_number: string | null;
    name: string;
    department: { name: string };
};
type RecordValue = {
    id: number;
    employee?: string;
    employee_number?: string | null;
    training_name?: string;
    provider?: string | null;
    start_date?: string;
    end_date?: string | null;
    scheduled_date?: string;
    completed_date?: string | null;
    notes?: string | null;
};
type FormData = {
    submission_token: string;
    employee_id: number | null;
    training_name: string;
    provider: string;
    start_date: string;
    end_date: string;
    scheduled_date: string;
    completed_date: string;
    notes: string;
};

export function HrgaDevelopmentForm({
    kind,
    mode,
    employees = [],
    submissionToken = '',
    record,
}: {
    kind: 'training' | 'medical';
    mode: 'create' | 'edit';
    employees?: EmployeeOption[];
    submissionToken?: string;
    record?: RecordValue;
}) {
    const training = kind === 'training';
    const base = training ? '/hr-ga/training' : '/hr-ga/medical';
    const title = training ? 'Training Karyawan' : 'Medical';
    const form = useForm<FormData>({
        submission_token: submissionToken,
        employee_id: null,
        training_name: record?.training_name ?? '',
        provider: record?.provider ?? '',
        start_date: record?.start_date ?? '',
        end_date: record?.end_date ?? '',
        scheduled_date: record?.scheduled_date ?? '',
        completed_date: record?.completed_date ?? '',
        notes: record?.notes ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (mode === 'create') form.post(base);
        else form.put(`${base}/${record?.id}`);
    };
    return (
        <div className="mx-auto max-w-3xl space-y-6">
            <Head
                title={`${mode === 'create' ? 'Tambah' : 'Koreksi'} ${title}`}
            />
            <Link
                href={base}
                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="size-4" />
                Kembali
            </Link>
            <PageTitle
                title={`${mode === 'create' ? 'Tambah' : 'Koreksi'} ${title}`}
                description={
                    training
                        ? 'Catat informasi training tanpa menetapkan kelulusan atau masa berlaku.'
                        : 'Hanya tanggal administrasi; jangan memasukkan diagnosis atau informasi kesehatan.'
                }
            />
            <Errors errors={form.errors} />
            <form onSubmit={submit} className="panel space-y-5 p-5">
                {mode === 'create' ? (
                    <Field label="Karyawan *" error={form.errors.employee_id}>
                        <select
                            className="field min-h-10 w-full rounded-md px-3"
                            required
                            value={form.data.employee_id ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    'employee_id',
                                    event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                )
                            }
                        >
                            <option value="">Pilih karyawan aktif</option>
                            {employees.map((employee) => (
                                <option key={employee.id} value={employee.id}>
                                    {employee.name}
                                    {employee.employee_number
                                        ? ` (${employee.employee_number})`
                                        : ''}{' '}
                                    · {employee.department.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                ) : (
                    <Field label="Karyawan">
                        <Input
                            readOnly
                            value={`${record?.employee ?? ''}${record?.employee_number ? ` (${record.employee_number})` : ''}`}
                        />
                    </Field>
                )}
                {training ? (
                    <>
                        <Field
                            label="Nama training *"
                            error={form.errors.training_name}
                        >
                            <Input
                                required
                                maxLength={160}
                                value={form.data.training_name}
                                onChange={(event) =>
                                    form.setData(
                                        'training_name',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Penyelenggara"
                            error={form.errors.provider}
                        >
                            <Input
                                maxLength={160}
                                value={form.data.provider}
                                onChange={(event) =>
                                    form.setData('provider', event.target.value)
                                }
                            />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Tanggal mulai *"
                                error={form.errors.start_date}
                            >
                                <Input
                                    required
                                    type="date"
                                    value={form.data.start_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'start_date',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Tanggal akhir"
                                error={form.errors.end_date}
                            >
                                <Input
                                    type="date"
                                    value={form.data.end_date}
                                    onChange={(event) =>
                                        form.setData(
                                            'end_date',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        <Field
                            label="Catatan administratif"
                            error={form.errors.notes}
                        >
                            <textarea
                                className="field min-h-24 w-full rounded-md p-3"
                                maxLength={3000}
                                value={form.data.notes}
                                onChange={(event) =>
                                    form.setData('notes', event.target.value)
                                }
                            />
                        </Field>
                    </>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field
                            label="Tanggal dijadwalkan *"
                            error={form.errors.scheduled_date}
                        >
                            <Input
                                required
                                type="date"
                                value={form.data.scheduled_date}
                                onChange={(event) =>
                                    form.setData(
                                        'scheduled_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Tanggal selesai"
                            error={form.errors.completed_date}
                        >
                            <Input
                                type="date"
                                value={form.data.completed_date}
                                onChange={(event) =>
                                    form.setData(
                                        'completed_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <p className="text-sm text-muted-foreground sm:col-span-2">
                            Tanggal selesai hanya mencatat administrasi
                            pemeriksaan; bukan hasil, diagnosis, atau penilaian
                            kelayakan kerja.
                        </p>
                    </div>
                )}
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {mode === 'create'
                            ? 'Simpan Catatan'
                            : 'Simpan Perubahan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

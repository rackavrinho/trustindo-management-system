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
    department_id: number;
};
type RecordValue = {
    id: number;
    employee_id?: number;
    employee: string;
    employee_number: string | null;
    attendance_date?: string;
    check_in_at?: string | null;
    check_out_at?: string | null;
    leave_type?: string;
    start_date?: string;
    end_date?: string;
    notes: string | null;
};
type Data = {
    submission_token: string;
    employee_id: number | null;
    attendance_date: string;
    check_in_at: string;
    check_out_at: string;
    leave_type: string;
    start_date: string;
    end_date: string;
    notes: string;
};

export function HrgaRecordForm({
    kind,
    mode,
    employees = [],
    submissionToken = '',
    record,
}: {
    kind: 'attendance' | 'leave';
    mode: 'create' | 'edit';
    employees?: EmployeeOption[];
    submissionToken?: string;
    record?: RecordValue;
}) {
    const attendance = kind === 'attendance';
    const base = attendance ? '/hr-ga/attendance' : '/hr-ga/leave';
    const title = attendance ? 'Presensi Karyawan' : 'Cuti';
    const form = useForm<Data>({
        submission_token: submissionToken,
        employee_id: record?.employee_id ?? null,
        attendance_date: record?.attendance_date ?? '',
        check_in_at: record?.check_in_at ?? '',
        check_out_at: record?.check_out_at ?? '',
        leave_type: record?.leave_type ?? '',
        start_date: record?.start_date ?? '',
        end_date: record?.end_date ?? '',
        notes: record?.notes ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (mode === 'create') form.post(base);
        else form.put(`${base}/${record?.id}`);
    };

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head
                title={`${mode === 'create' ? 'Tambah' : 'Koreksi'} ${title}`}
            />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={`${mode === 'create' ? 'Tambah' : 'Koreksi'} ${title}`}
                    description={
                        attendance
                            ? 'Pencatatan manual. Waktu pada form menggunakan Asia/Jakarta; sistem menyimpan timestamp UTC.'
                            : 'Catatan administratif. Pencatatan ini tidak menyatakan cuti telah disetujui.'
                    }
                />
                <Button asChild variant="outline">
                    <Link href={record ? `${base}/${record.id}` : base}>
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Errors errors={form.errors} />
                {mode === 'create' ? (
                    <Field label="Karyawan *" error={form.errors.employee_id}>
                        <select
                            required
                            className="field min-h-10 w-full rounded-md px-3"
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
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </Field>
                ) : (
                    <div className="rounded-md bg-muted/40 p-3 text-sm">
                        Karyawan: <strong>{record?.employee}</strong>
                        {record?.employee_number
                            ? ` (${record.employee_number})`
                            : ''}
                        . Referensi Employee tidak dapat diganti saat koreksi.
                    </div>
                )}
                {attendance ? (
                    <>
                        <Field
                            label="Tanggal presensi *"
                            error={form.errors.attendance_date}
                        >
                            <Input
                                required
                                type="date"
                                value={form.data.attendance_date}
                                onChange={(event) =>
                                    form.setData(
                                        'attendance_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Waktu masuk"
                                error={form.errors.check_in_at}
                            >
                                <Input
                                    type="datetime-local"
                                    value={form.data.check_in_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'check_in_at',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Waktu keluar"
                                error={form.errors.check_out_at}
                            >
                                <Input
                                    type="datetime-local"
                                    value={form.data.check_out_at}
                                    onChange={(event) =>
                                        form.setData(
                                            'check_out_at',
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </div>
                        {mode === 'create' && (
                            <p className="text-xs text-muted-foreground">
                                Satu karyawan hanya dapat memiliki satu presensi
                                per tanggal. Untuk koreksi, gunakan Edit
                                Presensi.
                            </p>
                        )}
                        <p className="text-xs text-muted-foreground">
                            Check-out boleh berada di tanggal berikutnya. Sistem
                            tidak menghitung keterlambatan, lembur, atau
                            payroll.
                        </p>
                    </>
                ) : (
                    <>
                        <Field
                            label="Jenis cuti *"
                            error={form.errors.leave_type}
                        >
                            <Input
                                required
                                maxLength={100}
                                value={form.data.leave_type}
                                onChange={(event) =>
                                    form.setData(
                                        'leave_type',
                                        event.target.value,
                                    )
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
                                label="Tanggal akhir *"
                                error={form.errors.end_date}
                            >
                                <Input
                                    required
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
                        <p className="text-xs text-muted-foreground">
                            Jenis cuti adalah teks administratif. Catatan bukan
                            persetujuan, dan tidak mengurangi saldo cuti.
                        </p>
                    </>
                )}
                <Field
                    label="Catatan administratif (opsional)"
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
                    <span className="mt-1 block text-xs text-muted-foreground">
                        Jangan masukkan diagnosis atau informasi kesehatan
                        sensitif.
                    </span>
                </Field>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {mode === 'create'
                            ? 'Simpan Catatan'
                            : 'Simpan Koreksi'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

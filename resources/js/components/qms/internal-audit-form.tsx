import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type DepartmentOption = { id: number; name: string };
type AuditorOption = {
    id: number;
    name: string;
    department: string;
};
type AuditValue = {
    id: number;
    audit_number: string;
    title: string;
    audit_type: string;
    department: { id: number; name: string };
    auditor: {
        id: number;
        name: string;
        department: string;
    } | null;
    scheduled_date: string;
    scope: string | null;
};
type FormData = {
    submission_token: string;
    audit_number: string;
    title: string;
    audit_type: string;
    department_id: number | '';
    auditor_employee_id: number | null | '';
    scheduled_date: string;
    scope: string;
};

export function InternalAuditForm({
    mode,
    departments,
    auditors,
    submissionToken = '',
    record,
}: {
    mode: 'create' | 'edit';
    departments: DepartmentOption[];
    auditors: AuditorOption[];
    submissionToken?: string;
    record?: AuditValue;
}) {
    const form = useForm<FormData>({
        submission_token: submissionToken,
        audit_number: record?.audit_number ?? '',
        title: record?.title ?? '',
        audit_type: record?.audit_type ?? '',
        department_id: record?.department.id ?? '',
        auditor_employee_id: record?.auditor?.id ?? '',
        scheduled_date: record?.scheduled_date ?? '',
        scope: record?.scope ?? '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const payload = (data: FormData) => ({
            ...data,
            department_id: Number(data.department_id),
            auditor_employee_id: data.auditor_employee_id || null,
        });
        form.transform(payload);
        if (mode === 'create') {
            form.post('/qms/internal-audits');
        } else if (record) {
            form.put(`/qms/internal-audits/${record.id}`);
        }
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head
                title={
                    mode === 'create'
                        ? 'Tambah Internal Audit'
                        : 'Edit Internal Audit'
                }
            />
            <Link
                href="/qms/internal-audits"
                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft aria-hidden="true" className="size-4" />
                Kembali ke Internal Audit
            </Link>
            <PageTitle
                title={
                    mode === 'create'
                        ? 'Tambah Internal Audit'
                        : 'Edit Internal Audit'
                }
                description="Pencatatan administratif audit. Status awal adalah Terjadwal; tidak ada approval atau temuan otomatis."
            />
            <Errors errors={form.errors as Record<string, string>} />
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Field label="Nomor audit *" error={form.errors.audit_number}>
                    <Input
                        required
                        maxLength={50}
                        value={form.data.audit_number}
                        onChange={(event) =>
                            form.setData('audit_number', event.target.value)
                        }
                    />
                </Field>
                <Field label="Judul / objek audit *" error={form.errors.title}>
                    <Input
                        required
                        maxLength={180}
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData('title', event.target.value)
                        }
                    />
                </Field>
                <Field label="Jenis audit *" error={form.errors.audit_type}>
                    <Input
                        required
                        maxLength={80}
                        value={form.data.audit_type}
                        onChange={(event) =>
                            form.setData('audit_type', event.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Department yang diaudit *"
                    error={form.errors.department_id}
                >
                    <select
                        required
                        className="field min-h-10 w-full rounded-md px-3 text-sm"
                        value={form.data.department_id}
                        onChange={(event) =>
                            form.setData(
                                'department_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            )
                        }
                    >
                        <option value="">Pilih department</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Auditor" error={form.errors.auditor_employee_id}>
                    <select
                        className="field min-h-10 w-full rounded-md px-3 text-sm"
                        value={form.data.auditor_employee_id ?? ''}
                        onChange={(event) =>
                            form.setData(
                                'auditor_employee_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : '',
                            )
                        }
                    >
                        <option value="">Belum ditentukan</option>
                        {auditors.map((auditor) => (
                            <option key={auditor.id} value={auditor.id}>
                                {auditor.name} · {auditor.department}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label="Tanggal audit *"
                    error={form.errors.scheduled_date}
                >
                    <Input
                        required
                        type="date"
                        value={form.data.scheduled_date}
                        onChange={(event) =>
                            form.setData('scheduled_date', event.target.value)
                        }
                    />
                </Field>
                <Field label="Ruang lingkup" error={form.errors.scope}>
                    <textarea
                        className="field min-h-28 w-full rounded-md px-3 py-2 text-sm"
                        maxLength={5000}
                        value={form.data.scope}
                        onChange={(event) =>
                            form.setData('scope', event.target.value)
                        }
                    />
                </Field>
                <div className="flex flex-wrap justify-end gap-2 border-t border-divider pt-4">
                    <Button type="button" variant="outline" asChild>
                        <Link href="/qms/internal-audits">Batal</Link>
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

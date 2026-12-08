import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Department = { id: number; name: string };
type Employee = {
    id: number;
    name: string;
    department_id: number;
    historical_assignment: boolean;
};
export type ProblemValue = {
    id: number;
    problem_number: string;
    title: string;
    problem_type: string;
    description: string;
    department: { id: number; name: string };
    responsible_employee: {
        id: number;
        name: string;
    } | null;
    reported_date: string;
    due_date: string | null;
    follow_up: string | null;
};
type Data = {
    submission_token: string;
    problem_number: string;
    title: string;
    problem_type: string;
    description: string;
    department_id: number | '';
    responsible_employee_id: number | '';
    reported_date: string;
    due_date: string;
    follow_up: string;
};

export function ProblemRecordForm({
    mode,
    departments,
    employees,
    submissionToken = '',
    defaultDepartmentId,
    record,
}: {
    mode: 'create' | 'edit';
    departments: Department[];
    employees: Employee[];
    submissionToken?: string;
    defaultDepartmentId?: number | null;
    record?: ProblemValue;
}) {
    const form = useForm<Data>({
        submission_token: submissionToken,
        problem_number: record?.problem_number ?? '',
        title: record?.title ?? '',
        problem_type: record?.problem_type ?? '',
        description: record?.description ?? '',
        department_id:
            record?.department.id ??
            defaultDepartmentId ??
            departments[0]?.id ??
            '',
        responsible_employee_id: record?.responsible_employee?.id ?? '',
        reported_date: record?.reported_date ?? '',
        due_date: record?.due_date ?? '',
        follow_up: record?.follow_up ?? '',
    });
    const departmentEmployees = employees.filter(
        (employee) =>
            employee.department_id === Number(form.data.department_id) ||
            employee.id === Number(form.data.responsible_employee_id),
    );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            department_id: Number(data.department_id),
            responsible_employee_id: data.responsible_employee_id || null,
            due_date: data.due_date || null,
            follow_up: data.follow_up || null,
        }));
        if (mode === 'create') form.post('/qms/problem-records');
        else if (record) form.put(`/qms/problem-records/${record.id}`);
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head
                title={
                    mode === 'create'
                        ? 'Tambah Problem Record'
                        : 'Edit Problem Record'
                }
            />
            <Link
                href="/qms/problem-records"
                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft aria-hidden="true" className="size-4" /> Kembali ke
                Problem Record
            </Link>
            <PageTitle
                title={
                    mode === 'create'
                        ? 'Tambah Problem Record'
                        : 'Edit Problem Record'
                }
                description="Pencatatan administratif. Status awal Terbuka; penyelesaian tidak menyatakan verifikasi resmi."
            />
            <Errors errors={form.errors as Record<string, string>} />
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Field
                    label="Nomor masalah *"
                    error={form.errors.problem_number}
                >
                    <Input
                        required
                        maxLength={50}
                        value={form.data.problem_number}
                        onChange={(e) =>
                            form.setData('problem_number', e.target.value)
                        }
                    />
                </Field>
                <Field label="Judul *" error={form.errors.title}>
                    <Input
                        required
                        maxLength={180}
                        value={form.data.title}
                        onChange={(e) => form.setData('title', e.target.value)}
                    />
                </Field>
                <Field label="Jenis masalah *" error={form.errors.problem_type}>
                    <Input
                        required
                        maxLength={80}
                        value={form.data.problem_type}
                        onChange={(e) =>
                            form.setData('problem_type', e.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Deskripsi masalah *"
                    error={form.errors.description}
                >
                    <textarea
                        required
                        maxLength={10000}
                        className="field min-h-28 w-full rounded-md px-3 py-2 text-sm"
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData('description', e.target.value)
                        }
                    />
                </Field>
                <Field label="Department *" error={form.errors.department_id}>
                    <select
                        required
                        className="field min-h-10 w-full rounded-md px-3 text-sm"
                        value={form.data.department_id}
                        onChange={(e) =>
                            form.setData((data) => ({
                                ...data,
                                department_id: Number(e.target.value),
                                responsible_employee_id: '',
                            }))
                        }
                    >
                        <option value="">Pilih department</option>
                        {departments.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label="Penanggung jawab"
                    error={form.errors.responsible_employee_id}
                >
                    <select
                        className="field min-h-10 w-full rounded-md px-3 text-sm"
                        value={form.data.responsible_employee_id}
                        onChange={(e) =>
                            form.setData(
                                'responsible_employee_id',
                                e.target.value ? Number(e.target.value) : '',
                            )
                        }
                    >
                        <option value="">Belum ditentukan</option>
                        {departmentEmployees.map((employee) => (
                            <option key={employee.id} value={employee.id}>
                                {employee.name}
                                {employee.historical_assignment
                                    ? ' · referensi historis (department Employee berubah)'
                                    : ''}
                            </option>
                        ))}
                    </select>
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Tanggal pelaporan *"
                        error={form.errors.reported_date}
                    >
                        <Input
                            type="date"
                            required
                            value={form.data.reported_date}
                            onChange={(e) =>
                                form.setData('reported_date', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Tenggat (opsional)"
                        error={form.errors.due_date}
                    >
                        <Input
                            type="date"
                            value={form.data.due_date}
                            onChange={(e) =>
                                form.setData('due_date', e.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field
                    label="Catatan tindak lanjut"
                    error={form.errors.follow_up}
                >
                    <textarea
                        maxLength={10000}
                        className="field min-h-24 w-full rounded-md px-3 py-2 text-sm"
                        value={form.data.follow_up}
                        onChange={(e) =>
                            form.setData('follow_up', e.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

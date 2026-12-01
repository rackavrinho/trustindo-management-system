import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Department = { id: number; name: string };
type Position = { id: number; department_id: number; name: string };
type EmployeeValues = {
    id?: number;
    employee_number: string | null;
    name: string;
    department_id: number;
    position_id: number | null;
    join_date: string | null;
};

export function EmployeeForm({
    mode,
    employee,
    departments,
    positions,
}: {
    mode: 'create' | 'edit';
    employee?: EmployeeValues;
    departments: Department[];
    positions: Position[];
}) {
    const form = useForm<{
        employee_number: string;
        name: string;
        department_id: number | null;
        position_id: number | null;
        join_date: string | null;
    }>({
        employee_number: employee?.employee_number ?? '',
        name: employee?.name ?? '',
        department_id: employee?.department_id ?? null,
        position_id: employee?.position_id ?? null,
        join_date: employee?.join_date ?? '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (mode === 'create') form.post('/hr-ga/employees');
        else form.put(`/hr-ga/employees/${employee?.id}`);
    };
    const availablePositions = positions.filter(
        (position) => position.department_id === form.data.department_id,
    );

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head
                title={mode === 'create' ? 'Tambah Karyawan' : 'Ubah Karyawan'}
            />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={
                        mode === 'create' ? 'Tambah Karyawan' : 'Ubah Karyawan'
                    }
                    description="Employee Record tidak membuat atau mengubah User Account."
                />
                <Button asChild variant="outline">
                    <Link
                        href={
                            employee
                                ? `/hr-ga/employees/${employee.id}`
                                : '/hr-ga/employees'
                        }
                    >
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Errors errors={form.errors} />
                <Field
                    label="Nomor karyawan"
                    error={form.errors.employee_number}
                >
                    <Input
                        maxLength={50}
                        value={form.data.employee_number ?? ''}
                        onChange={(event) =>
                            form.setData('employee_number', event.target.value)
                        }
                    />
                </Field>
                <Field label="Nama karyawan *" error={form.errors.name}>
                    <Input
                        required
                        maxLength={160}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </Field>
                <Field label="Department *" error={form.errors.department_id}>
                    <select
                        required
                        className="field min-h-10 w-full rounded-md px-3"
                        value={form.data.department_id ?? ''}
                        onChange={(event) => {
                            form.setData(
                                'department_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : null,
                            );
                            form.setData('position_id', null);
                        }}
                    >
                        <option value="">Pilih Department</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Position" error={form.errors.position_id}>
                    <select
                        className="field min-h-10 w-full rounded-md px-3"
                        value={form.data.position_id ?? ''}
                        onChange={(event) =>
                            form.setData(
                                'position_id',
                                event.target.value
                                    ? Number(event.target.value)
                                    : null,
                            )
                        }
                    >
                        <option value="">Tidak ditentukan</option>
                        {availablePositions.map((position) => (
                            <option key={position.id} value={position.id}>
                                {position.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field
                    label="Tanggal mulai kerja"
                    error={form.errors.join_date}
                >
                    <Input
                        type="date"
                        value={form.data.join_date ?? ''}
                        onChange={(event) =>
                            form.setData('join_date', event.target.value)
                        }
                    />
                </Field>
                <p className="text-sm text-muted-foreground">
                    Status awal: Aktif. Data field merupakan rancangan minimum
                    sementara.
                </p>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {mode === 'create'
                            ? 'Simpan Karyawan'
                            : 'Simpan Perubahan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department: string;
    position: string | null;
    employment_status: string;
    created_at: string;
    canUpdate: boolean;
};
type Props = {
    employees: Paginated<Employee>;
    summary: { total: number; active: number; inactive: number };
    filters: { search: string; department_id: number | ''; status: string };
    departments: { id: number; name: string }[];
    canCreate: boolean;
};

export default function EmployeesIndex({
    employees,
    summary,
    filters,
    departments,
    canCreate,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [departmentId, setDepartmentId] = useState(
        String(filters.department_id),
    );
    const [status, setStatus] = useState(filters.status);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            '/hr-ga/employees',
            {
                search: search || undefined,
                department_id: departmentId || undefined,
                status: status || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setDepartmentId('');
        setStatus('');
        router.get(
            '/hr-ga/employees',
            {},
            { preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Karyawan" />
            <PageTitle
                title="Karyawan"
                description="Employee Record terpisah dari User Account. Akses mengikuti permission Employee yang diberikan secara eksplisit."
            />
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title="Total Karyawan" value={summary.total} />
                <Summary title="Aktif" value={summary.active} />
                <Summary title="Perlu dilengkapi" value={null} />
                <Summary title="Baru" value={null} />
                <Summary title="Tidak aktif" value={summary.inactive} />
            </div>
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex flex-col justify-end gap-2 border-b border-divider pb-4 sm:flex-row">
                    <FilterSheet
                        title="Filter Karyawan"
                        description="Cari karyawan berdasarkan nama, nomor, department, atau status."
                        onApply={submit}
                        onReset={reset}
                    >
                        <section className="space-y-4 rounded-xl border border-divider p-4">
                            <label className="block">
                                <span className="label">Pencarian</span>
                                <Input
                                    aria-label="Cari karyawan"
                                    placeholder="Nama atau nomor karyawan"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                <span className="label">Department</span>
                                <select
                                    aria-label="Filter department"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={departmentId}
                                    onChange={(event) =>
                                        setDepartmentId(event.target.value)
                                    }
                                >
                                    <option value="">Semua Department</option>
                                    {departments.map((department) => (
                                        <option
                                            key={department.id}
                                            value={department.id}
                                        >
                                            {department.name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="block">
                                <span className="label">Status</span>
                                <select
                                    aria-label="Filter status"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={status}
                                    onChange={(event) =>
                                        setStatus(event.target.value)
                                    }
                                >
                                    <option value="">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">
                                        Tidak aktif
                                    </option>
                                </select>
                            </label>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href="/hr-ga/employees/create">
                                <Plus className="size-4" />
                                Tambah data
                            </Link>
                        </Button>
                    )}
                </div>
                {employees.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label="Daftar Karyawan"
                        tabIndex={0}
                    >
                        <table className="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr className="text-muted-foreground">
                                    <th className="p-3">Nomor</th>
                                    <th className="p-3">Nama / Relasi</th>
                                    <th className="p-3">Jenis Data</th>
                                    <th className="p-3">Penanggung jawab</th>
                                    <th className="p-3">Tanggal dibuat</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {employees.data.map((employee) => (
                                    <tr
                                        key={employee.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">
                                            {employee.employee_number ?? '—'}
                                        </td>
                                        <td className="p-3">
                                            <span className="font-semibold">
                                                {employee.name}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {employee.department}
                                                {employee.position
                                                    ? ` · ${employee.position}`
                                                    : ''}
                                            </span>
                                        </td>
                                        <td className="p-3">Employee Record</td>
                                        <td className="p-3">—</td>
                                        <td className="p-3">
                                            {formatDate(employee.created_at)}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge
                                                status={
                                                    employee.employment_status
                                                }
                                            />
                                        </td>
                                        <td className="p-3">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/hr-ga/employees/${employee.id}`}
                                                    label={`Lihat ${employee.name}`}
                                                    icon={Eye}
                                                />
                                                {employee.canUpdate && (
                                                    <TableRowAction
                                                        href={`/hr-ga/employees/${employee.id}/edit`}
                                                        label={`Edit ${employee.name}`}
                                                        icon={Pencil}
                                                    />
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <RecordEmpty
                        title="Belum ada data karyawan"
                        description="Data Employee Record yang dapat Anda akses akan ditampilkan di sini."
                        createHref={
                            canCreate ? '/hr-ga/employees/create' : undefined
                        }
                        createLabel="Tambah data"
                    />
                )}
                <Pagination page={employees} />
            </section>
        </div>
    );
}

function Summary({ title, value }: { title: string; value: number | null }) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm font-normal text-muted-foreground">
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="px-4 text-xl font-semibold">
                {value === null ? (
                    <span className="text-sm font-normal text-muted-foreground">
                        Belum ditentukan
                    </span>
                ) : (
                    value
                )}
            </CardContent>
        </Card>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department: string;
    position: string | null;
    employment_status: string;
    created_at: string;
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

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Karyawan" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Karyawan"
                    description="Employee Record terpisah dari User Account. Akses mengikuti permission Employee yang diberikan secara eksplisit."
                />
                {canCreate && (
                    <Button asChild>
                        <Link href="/hr-ga/employees/create">
                            <Plus className="size-4" />
                            Tambah data
                        </Link>
                    </Button>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title="Total Karyawan" value={summary.total} />
                <Summary title="Aktif" value={summary.active} />
                <Summary title="Perlu dilengkapi" value="Belum ditentukan" />
                <Summary title="Baru" value="Belum ditentukan" />
                <Summary title="Tidak aktif" value={summary.inactive} />
            </div>
            <section className="panel space-y-4 p-4 sm:p-5">
                <form
                    onSubmit={submit}
                    className="flex flex-col gap-2 md:flex-row"
                >
                    <div className="flex min-w-0 flex-1 gap-2">
                        <Input
                            aria-label="Cari karyawan"
                            placeholder="Cari nama atau nomor karyawan"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button type="submit" variant="outline">
                            <Search className="size-4" />
                            Cari
                        </Button>
                    </div>
                    <select
                        aria-label="Filter department"
                        className="field min-h-9 rounded-md px-3 text-sm"
                        value={departmentId}
                        onChange={(event) =>
                            setDepartmentId(event.target.value)
                        }
                    >
                        <option value="">Semua Department</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                    <select
                        aria-label="Filter status"
                        className="field min-h-9 rounded-md px-3 text-sm"
                        value={status}
                        onChange={(event) => setStatus(event.target.value)}
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak aktif</option>
                    </select>
                    <Button type="submit" variant="outline">
                        Filter
                    </Button>
                </form>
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
                                    <th className="p-3">Aksi</th>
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
                                            <Link
                                                className="font-semibold text-primary hover:underline"
                                                href={`/hr-ga/employees/${employee.id}`}
                                            >
                                                {employee.name}
                                            </Link>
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
                                            {new Date(
                                                employee.created_at,
                                            ).toLocaleDateString('id-ID')}
                                        </td>
                                        <td className="p-3">
                                            <StatusBadge
                                                status={
                                                    employee.employment_status
                                                }
                                            />
                                        </td>
                                        <td className="p-3">
                                            <Link
                                                href={`/hr-ga/employees/${employee.id}`}
                                            >
                                                Detail
                                            </Link>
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
                    />
                )}
                <Pagination page={employees} />
            </section>
        </div>
    );
}

function Summary({ title, value }: { title: string; value: number | string }) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4">
                <CardTitle className="text-sm font-normal text-muted-foreground">
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="px-4 text-xl font-semibold">
                {value}
            </CardContent>
        </Card>
    );
}

import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

export type HrgaListRecord = {
    id: number;
    employee: string;
    employee_number: string | null;
    department: string;
    first_date: string;
    second_date?: string | null;
    label: string;
    time_in?: string | null;
    time_out?: string | null;
};

type Props = {
    kind: 'attendance' | 'leave';
    records: Paginated<HrgaListRecord>;
    summary: { total: number };
    filters: {
        search: string;
        employee_id: number | '';
        department_id: number | '';
        from: string;
        to: string;
    };
    employees: {
        id: number;
        employee_number: string | null;
        name: string;
        department_id: number;
    }[];
    departments: { id: number; name: string }[];
    canCreate: boolean;
    canUpdate: boolean;
};

const pendingCards = ['Menunggu', 'Diproses', 'Selesai', 'Perlu review'];

export function HrgaRecordIndex({
    kind,
    records,
    summary,
    filters,
    employees,
    departments,
    canCreate,
    canUpdate,
}: Props) {
    const isAttendance = kind === 'attendance';
    const base = isAttendance ? '/hr-ga/attendance' : '/hr-ga/leave';
    const title = isAttendance ? 'Presensi Karyawan' : 'Cuti';
    const [search, setSearch] = useState(filters.search);
    const [employeeId, setEmployeeId] = useState(String(filters.employee_id));
    const [departmentId, setDepartmentId] = useState(
        String(filters.department_id),
    );
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get(
            base,
            {
                search: search || undefined,
                employee_id: employeeId || undefined,
                department_id: departmentId || undefined,
                from: from || undefined,
                to: to || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title={title} />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={title}
                    description={
                        isAttendance
                            ? 'Catatan presensi manual; waktu dicatat dalam zona Asia/Jakarta dan disimpan sebagai UTC.'
                            : 'Catatan administratif cuti; pencatatan ini bukan bukti persetujuan.'
                    }
                />
                {canCreate && (
                    <Button asChild>
                        <Link href={`${base}/create`}>
                            <Plus className="size-4" />
                            Tambah data
                        </Link>
                    </Button>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title={`Total ${title}`} value={summary.total} />
                {pendingCards.map((card) => (
                    <Summary key={card} title={card} value="Belum ditentukan" />
                ))}
            </div>
            <section className="panel space-y-4 p-4 sm:p-5">
                <form
                    onSubmit={submit}
                    className="grid gap-2 md:grid-cols-2 xl:grid-cols-6"
                >
                    <div className="flex min-w-0 gap-2 xl:col-span-2">
                        <Input
                            aria-label={`Cari ${title}`}
                            placeholder="Cari nama, nomor, atau jenis data"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            aria-label="Cari"
                        >
                            <Search className="size-4" />
                            Cari
                        </Button>
                    </div>
                    <select
                        aria-label="Filter karyawan"
                        className="field min-h-9 rounded-md px-3 text-sm"
                        value={employeeId}
                        onChange={(event) => setEmployeeId(event.target.value)}
                    >
                        <option value="">Semua Karyawan</option>
                        {employees.map((employee) => (
                            <option key={employee.id} value={employee.id}>
                                {employee.name}
                                {employee.employee_number
                                    ? ` (${employee.employee_number})`
                                    : ''}
                            </option>
                        ))}
                    </select>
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
                    <Input
                        aria-label="Tanggal mulai filter"
                        type="date"
                        value={from}
                        onChange={(event) => setFrom(event.target.value)}
                    />
                    <div className="flex gap-2">
                        <Input
                            aria-label="Tanggal akhir filter"
                            type="date"
                            value={to}
                            onChange={(event) => setTo(event.target.value)}
                        />
                        <Button type="submit" variant="outline">
                            Filter
                        </Button>
                    </div>
                </form>
                {records.data.length ? (
                    <div
                        className="overflow-x-auto rounded-sm"
                        role="region"
                        aria-label={`Daftar ${title}`}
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
                                {records.data.map((record) => (
                                    <tr
                                        key={record.id}
                                        className="border-t border-divider"
                                    >
                                        <td className="p-3">{record.id}</td>
                                        <td className="p-3">
                                            <Link
                                                className="font-semibold text-primary hover:underline"
                                                href={`${base}/${record.id}`}
                                            >
                                                {record.employee}
                                            </Link>
                                            <span className="block text-xs text-muted-foreground">
                                                {record.employee_number ?? '—'}{' '}
                                                · {record.department}
                                            </span>
                                        </td>
                                        <td className="p-3">{record.label}</td>
                                        <td className="p-3">—</td>
                                        <td className="p-3">
                                            {new Date(
                                                record.first_date,
                                            ).toLocaleDateString('id-ID')}
                                        </td>
                                        <td className="p-3">
                                            Catatan administratif
                                        </td>
                                        <td className="p-3">
                                            <Link href={`${base}/${record.id}`}>
                                                Detail
                                            </Link>
                                            {canUpdate && (
                                                <>
                                                    {' '}
                                                    ·{' '}
                                                    <Link
                                                        href={`${base}/${record.id}/edit`}
                                                    >
                                                        Koreksi
                                                    </Link>
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <RecordEmpty
                        title="Belum ada catatan"
                        description="Catatan yang sesuai dengan filter dan akses Anda akan muncul di sini."
                    />
                )}
                <Pagination page={records} />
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
            <CardContent className="px-4 text-lg font-semibold">
                {value}
            </CardContent>
        </Card>
    );
}

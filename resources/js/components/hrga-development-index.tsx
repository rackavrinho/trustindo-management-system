import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { TableRowAction } from '@/components/table-row-action';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type RecordRow = {
    id: number;
    employee: string;
    employee_number: string | null;
    department: string;
    training_name?: string;
    provider?: string | null;
    start_date?: string;
    end_date?: string | null;
    scheduled_date?: string;
    completed_date?: string | null;
    created_at: string;
};

type Props = {
    kind: 'training' | 'medical';
    records: Paginated<RecordRow>;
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

export function HrgaDevelopmentIndex({
    kind,
    records,
    summary,
    filters,
    employees,
    departments,
    canCreate,
    canUpdate,
}: Props) {
    const training = kind === 'training';
    const base = training ? '/hr-ga/training' : '/hr-ga/medical';
    const title = training ? 'Training Karyawan' : 'Medical';
    const categories = training
        ? ['Terjadwal', 'Berjalan', 'Lulus', 'Perlu pelatihan']
        : ['Terjadwal', 'Pemeriksaan', 'Selesai', 'Tindak lanjut'];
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
    const reset = () => {
        setSearch('');
        setEmployeeId('');
        setDepartmentId('');
        setFrom('');
        setTo('');
        router.get(base, {}, { preserveScroll: true, replace: true });
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title={title} />
            <PageTitle
                title={title}
                description={
                    training
                        ? 'Pencatatan training administratif; tanggal selesai bukan bukti kelulusan atau masa berlaku sertifikat.'
                        : 'Metadata jadwal pemeriksaan administratif saja; bukan diagnosis atau penilaian kelayakan kerja.'
                }
            />
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title={`Total ${title}`} value={summary.total} />
                {categories.map((category) => (
                    <Summary key={category} title={category} value={null} />
                ))}
            </div>
            <section className="panel p-4 sm:p-5">
                <div className="mb-5 flex flex-col justify-end gap-2 border-b border-divider pb-4 sm:flex-row">
                    <FilterSheet
                        title={`Filter ${title}`}
                        description="Atur pencarian, karyawan, department, dan rentang tanggal."
                        onApply={submit}
                        onReset={reset}
                    >
                        <section className="space-y-4 rounded-xl border border-divider p-4">
                            <label className="block">
                                <span className="label">Pencarian</span>
                                <Input
                                    aria-label={`Cari ${title}`}
                                    placeholder="Nama, nomor karyawan, atau jenis data"
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                />
                            </label>
                            <label className="block">
                                <span className="label">Karyawan</span>
                                <select
                                    aria-label="Filter karyawan"
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={employeeId}
                                    onChange={(event) =>
                                        setEmployeeId(event.target.value)
                                    }
                                >
                                    <option value="">Semua Karyawan</option>
                                    {employees.map((employee) => (
                                        <option
                                            key={employee.id}
                                            value={employee.id}
                                        >
                                            {employee.name}
                                            {employee.employee_number
                                                ? ` (${employee.employee_number})`
                                                : ''}
                                        </option>
                                    ))}
                                </select>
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
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label className="block">
                                    <span className="label">Tanggal mulai</span>
                                    <Input
                                        aria-label="Tanggal mulai filter"
                                        type="date"
                                        value={from}
                                        onChange={(event) =>
                                            setFrom(event.target.value)
                                        }
                                    />
                                </label>
                                <label className="block">
                                    <span className="label">Tanggal akhir</span>
                                    <Input
                                        aria-label="Tanggal akhir filter"
                                        type="date"
                                        value={to}
                                        onChange={(event) =>
                                            setTo(event.target.value)
                                        }
                                    />
                                </label>
                            </div>
                        </section>
                    </FilterSheet>
                    {canCreate && (
                        <Button asChild>
                            <Link href={`${base}/create`}>
                                <Plus className="size-4" />
                                Tambah data
                            </Link>
                        </Button>
                    )}
                </div>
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
                                    <th className="p-3 text-right">Aksi</th>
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
                                            <span className="font-semibold">
                                                {record.employee}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {record.employee_number ?? '—'}{' '}
                                                · {record.department}
                                            </span>
                                        </td>
                                        <td className="p-3">
                                            {training
                                                ? record.training_name
                                                : 'Administrasi Medical'}
                                        </td>
                                        <td className="p-3">—</td>
                                        <td className="p-3">
                                            {new Date(
                                                record.created_at,
                                            ).toLocaleDateString('id-ID')}
                                        </td>
                                        <td className="p-3">
                                            Belum ditentukan
                                        </td>
                                        <td className="p-3">
                                            <div className="flex items-center justify-end gap-1">
                                                <TableRowAction
                                                    href={`${base}/${record.id}`}
                                                    label={`Lihat data ${record.id}`}
                                                    icon={Eye}
                                                />
                                                {canUpdate && (
                                                    <TableRowAction
                                                        href={`${base}/${record.id}/edit`}
                                                        label={`Edit data ${record.id}`}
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
                        title={
                            training
                                ? 'Belum ada catatan training'
                                : 'Belum ada catatan medical'
                        }
                        description="Catatan yang sesuai filter dan izin Anda akan muncul di sini."
                        createHref={canCreate ? `${base}/create` : undefined}
                        createLabel="Tambah data"
                    />
                )}
                <Pagination page={records} />
            </section>
        </div>
    );
}

function Summary({ title, value }: { title: string; value: number | null }) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4 pb-0">
                <CardTitle className="text-sm font-normal text-muted-foreground">
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="px-4 text-lg font-semibold">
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

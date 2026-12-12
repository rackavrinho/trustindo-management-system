import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { TableRowAction } from '@/components/table-row-action';
import { ProblemRecordStatus } from '@/components/qms/problem-record-status';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Row = {
    id: number;
    problem_number: string;
    title: string;
    problem_type: string;
    department: string;
    responsible: string | null;
    reported_date: string;
    due_date: string | null;
    status: string;
    overdue: boolean;
    canUpdate: boolean;
};
type Props = {
    records: Paginated<Row>;
    summary: {
        total: number;
        open: number;
        in_progress: number;
        completed: number;
        overdue: number;
    };
    filters: {
        search: string;
        department_id: number | '';
        status: string;
        from: string;
        to: string;
        overdue: boolean;
    };
    departments: { id: number; name: string }[];
    canCreate: boolean;
};
const statuses = [
    { value: 'open', label: 'Terbuka' },
    { value: 'in_progress', label: 'Ditangani' },
    { value: 'completed', label: 'Selesai' },
];

export default function ProblemRecordsIndex({
    records,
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
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [overdue, setOverdue] = useState(filters.overdue);
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(
            '/qms/problem-records',
            {
                search: search || undefined,
                department_id: departmentId || undefined,
                status: status || undefined,
                from: from || undefined,
                to: to || undefined,
                overdue: overdue ? 1 : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };
    const reset = () => {
        setSearch('');
        setDepartmentId('');
        setStatus('');
        setFrom('');
        setTo('');
        setOverdue(false);
        router.get(
            '/qms/problem-records',
            {},
            { preserveScroll: true, replace: true },
        );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Problem Record" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Problem Record"
                    description="Pencatatan administratif masalah dan tindak lanjut. Status Selesai tidak menyatakan verifikasi atau penutupan resmi."
                />
                {canCreate && (
                    <Button asChild>
                        <Link href="/qms/problem-records/create">
                            <Plus aria-hidden="true" className="mr-2 size-4" />
                            Tambah data
                        </Link>
                    </Button>
                )}
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title="Total Problem Record" value={summary.total} />
                <Summary title="Terbuka" value={summary.open} />
                <Summary title="Ditangani" value={summary.in_progress} />
                <Summary title="Selesai" value={summary.completed} />
                <Summary title="Terlambat" value={summary.overdue} />
            </div>
            <section className="panel min-w-0 p-4 sm:p-5">
                <div className="mb-4 flex flex-col gap-3 border-b border-divider pb-4 sm:flex-row sm:items-center">
                    <form
                        onSubmit={apply}
                        className="flex min-w-0 flex-1 gap-2"
                    >
                        <Input
                            aria-label="Cari nomor atau judul masalah"
                            placeholder="Cari nomor atau judul masalah..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            aria-label="Cari"
                        >
                            <Search aria-hidden="true" className="size-4" />
                        </Button>
                    </form>
                    <FilterSheet
                        title="Filter Problem Record"
                        description="Filter department, status, tanggal pelaporan, dan keterlambatan."
                        onApply={apply}
                        onReset={reset}
                    >
                        <label className="block">
                            <span className="label">Department</span>
                            <select
                                className="field min-h-10 w-full rounded-md px-3 text-sm"
                                value={departmentId}
                                onChange={(e) =>
                                    setDepartmentId(e.target.value)
                                }
                            >
                                <option value="">
                                    Semua department dalam akses
                                </option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block">
                            <span className="label">Status</span>
                            <select
                                className="field min-h-10 w-full rounded-md px-3 text-sm"
                                value={status}
                                onChange={(e) => setStatus(e.target.value)}
                            >
                                <option value="">Semua status</option>
                                {statuses.map((s) => (
                                    <option key={s.value} value={s.value}>
                                        {s.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="block">
                                <span className="label">
                                    Tanggal pelaporan mulai
                                </span>
                                <Input
                                    type="date"
                                    value={from}
                                    onChange={(e) => setFrom(e.target.value)}
                                />
                            </label>
                            <label className="block">
                                <span className="label">
                                    Tanggal pelaporan akhir
                                </span>
                                <Input
                                    type="date"
                                    value={to}
                                    onChange={(e) => setTo(e.target.value)}
                                />
                            </label>
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={overdue}
                                onChange={(e) => setOverdue(e.target.checked)}
                            />
                            Hanya yang terlambat
                        </label>
                    </FilterSheet>
                </div>
                {records.data.length === 0 ? (
                    <RecordEmpty
                        title="Belum ada Problem Record"
                        description="Record dalam cakupan department dan filter Anda akan muncul di sini."
                        createHref={
                            canCreate
                                ? '/qms/problem-records/create'
                                : undefined
                        }
                        createLabel="Tambah Problem Record"
                    />
                ) : (
                    <div className="w-full overflow-x-auto">
                        <table className="w-full min-w-[850px] text-left text-sm">
                            <thead className="border-b border-divider text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-3 font-medium">
                                        Nomor
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Nama / Relasi
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Jenis Data
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Penanggung jawab
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Tanggal dibuat
                                    </th>
                                    <th className="px-3 py-3 font-medium">
                                        Status
                                    </th>
                                    <th className="px-3 py-3 text-right font-medium">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {records.data.map((record) => (
                                    <tr
                                        key={record.id}
                                        className="border-b border-divider last:border-0"
                                    >
                                        <td className="px-3 py-3 font-medium">
                                            {record.problem_number}
                                        </td>
                                        <td className="px-3 py-3">
                                            <span>{record.title}</span>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {record.department}
                                            </p>
                                        </td>
                                        <td className="px-3 py-3">
                                            {record.problem_type}
                                        </td>
                                        <td className="px-3 py-3">
                                            {record.responsible ??
                                                'Belum ditentukan'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {formatDate(record.reported_date)}
                                            {record.overdue && (
                                                <p className="mt-1 text-xs font-medium text-destructive">
                                                    Terlambat · tenggat{' '}
                                                    {formatDate(
                                                        record.due_date,
                                                    )}
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            <ProblemRecordStatus
                                                status={record.status}
                                            />
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/qms/problem-records/${record.id}`}
                                                    label={`Lihat masalah ${record.problem_number}`}
                                                    icon={Eye}
                                                />
                                                {record.canUpdate && (
                                                    <TableRowAction
                                                        href={`/qms/problem-records/${record.id}/edit`}
                                                        label={`Edit masalah ${record.problem_number}`}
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
                )}
                <Pagination page={records} />
            </section>
        </div>
    );
}

function Summary({ title, value }: { title: string; value: number }) {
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

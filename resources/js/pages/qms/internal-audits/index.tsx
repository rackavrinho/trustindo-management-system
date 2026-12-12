import { Head, Link, router } from '@inertiajs/react';
import { Eye, Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { FilterSheet } from '@/components/filter-sheet';
import { TableRowAction } from '@/components/table-row-action';
import { InternalAuditStatus } from '@/components/qms/internal-audit-status';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type AuditRow = {
    id: number;
    audit_number: string;
    title: string;
    audit_type: string;
    department: string;
    auditor: string | null;
    scheduled_date: string;
    status: string;
    created_at: string | null;
    canUpdate: boolean;
};
type Filters = {
    search: string;
    department_id: number | '';
    status: string;
    from: string;
    to: string;
};
type Props = {
    records: Paginated<AuditRow>;
    summary: {
        total: number;
        scheduled: number;
        in_progress: number;
        completed: number;
        open_findings: null;
    };
    filters: Filters;
    departments: { id: number; name: string }[];
    canCreate: boolean;
};

const statuses = [
    { value: 'scheduled', label: 'Terjadwal' },
    { value: 'in_progress', label: 'Berjalan' },
    { value: 'completed', label: 'Selesai' },
];

export default function InternalAuditsIndex({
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

    const applyFilters = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(
            '/qms/internal-audits',
            {
                search: search || undefined,
                department_id: departmentId || undefined,
                status: status || undefined,
                from: from || undefined,
                to: to || undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        setDepartmentId('');
        setStatus('');
        setFrom('');
        setTo('');
        router.get(
            '/qms/internal-audits',
            {},
            { preserveScroll: true, replace: true },
        );
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Internal Audit" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Internal Audit"
                    description="Administrasi jadwal dan status audit. Pencatatan ini bukan pernyataan sertifikasi atau hasil audit resmi."
                />
                {canCreate && (
                    <Button asChild>
                        <Link href="/qms/internal-audits/create">
                            <Plus aria-hidden="true" className="mr-2 size-4" />
                            Tambah data
                        </Link>
                    </Button>
                )}
            </div>

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <Summary title="Total Internal Audit" value={summary.total} />
                <Summary title="Terjadwal" value={summary.scheduled} />
                <Summary title="Berjalan" value={summary.in_progress} />
                <Summary title="Selesai" value={summary.completed} />
                <Summary title="Temuan terbuka" value={summary.open_findings} />
            </div>

            <section className="panel min-w-0 p-4 sm:p-5">
                <div className="mb-4 flex flex-col gap-3 border-b border-divider pb-4 sm:flex-row sm:items-center">
                    <form
                        onSubmit={(event) => applyFilters(event)}
                        className="flex min-w-0 flex-1 gap-2"
                    >
                        <Input
                            aria-label="Cari nomor atau judul audit"
                            placeholder="Cari nomor atau judul audit..."
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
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
                        title="Filter Internal Audit"
                        description="Filter department, status administratif, dan tanggal jadwal."
                        onApply={(event) => applyFilters(event)}
                        onReset={resetFilters}
                    >
                        <label className="block">
                            <span className="label">Department</span>
                            <select
                                className="field min-h-10 w-full rounded-md px-3 text-sm"
                                value={departmentId}
                                onChange={(event) =>
                                    setDepartmentId(event.target.value)
                                }
                            >
                                <option value="">
                                    Semua department dalam akses
                                </option>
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
                            <span className="label">Status administratif</span>
                            <select
                                className="field min-h-10 w-full rounded-md px-3 text-sm"
                                value={status}
                                onChange={(event) =>
                                    setStatus(event.target.value)
                                }
                            >
                                <option value="">Semua status</option>
                                {statuses.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="block">
                                <span className="label">Tanggal mulai</span>
                                <Input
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
                                    type="date"
                                    value={to}
                                    onChange={(event) =>
                                        setTo(event.target.value)
                                    }
                                />
                            </label>
                        </div>
                    </FilterSheet>
                </div>

                {records.data.length === 0 ? (
                    <RecordEmpty
                        title="Belum ada Internal Audit"
                        description="Record dalam cakupan department dan filter Anda akan muncul di sini."
                        createHref={
                            canCreate
                                ? '/qms/internal-audits/create'
                                : undefined
                        }
                        createLabel="Tambah Internal Audit"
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
                                        Tanggal audit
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
                                            {record.audit_number}
                                        </td>
                                        <td className="px-3 py-3">
                                            <span>{record.title}</span>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {record.department}
                                            </p>
                                        </td>
                                        <td className="px-3 py-3">
                                            {record.audit_type}
                                        </td>
                                        <td className="px-3 py-3">
                                            {record.auditor ??
                                                'Belum ditentukan'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {formatDate(record.scheduled_date)}
                                        </td>
                                        <td className="px-3 py-3">
                                            <InternalAuditStatus
                                                status={record.status}
                                            />
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <div className="flex justify-end">
                                                <TableRowAction
                                                    href={`/qms/internal-audits/${record.id}`}
                                                    label={`Lihat audit ${record.audit_number}`}
                                                    icon={Eye}
                                                />
                                                {record.canUpdate && (
                                                    <TableRowAction
                                                        href={`/qms/internal-audits/${record.id}/edit`}
                                                        label={`Edit audit ${record.audit_number}`}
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

function Summary({ title, value }: { title: string; value: number | null }) {
    return (
        <Card className="gap-2 py-4">
            <CardHeader className="px-4">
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

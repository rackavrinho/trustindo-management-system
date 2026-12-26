import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { ProblemRecordStatus } from '@/components/qms/problem-record-status';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';
import type { ProblemValue } from '@/components/qms/problem-record-form';

type Record = ProblemValue & {
    problem_type: string;
    department: { id: number; name: string };
    reported_date: string;
    due_date: string | null;
    status: string;
    overdue: boolean;
    responsible_employee: {
        id: number;
        name: string;
    } | null;
    creator: string;
    created_at: string | null;
    updated_at: string | null;
};
export default function ShowProblemRecord({
    record,
    canUpdate,
    canChangeStatus,
    statusOptions,
}: {
    record: Record;
    canUpdate: boolean;
    canChangeStatus: boolean;
    statusOptions: { value: string; label: string }[];
}) {
    const [status, setStatus] = useState(record.status);
    const form = useForm({ status });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.patch(`/qms/problem-records/${record.id}/status`);
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title={`Problem Record ${record.problem_number}`} />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={record.title}
                    description={`Problem Record ${record.problem_number} · ${record.department.name}`}
                />
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href="/qms/problem-records">Kembali</Link>
                    </Button>
                    {canUpdate && (
                        <Button asChild>
                            <Link
                                href={`/qms/problem-records/${record.id}/edit`}
                            >
                                Edit
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <Card>
                <CardHeader>
                    <CardTitle className="flex flex-wrap items-center justify-between gap-3">
                        <span>Informasi Problem Record</span>
                        <ProblemRecordStatus status={record.status} />
                    </CardTitle>
                </CardHeader>
                <CardContent className="grid gap-5 sm:grid-cols-2">
                    <Detail label="Jenis masalah" value={record.problem_type} />
                    <Detail label="Department" value={record.department.name} />
                    <Detail
                        label="Penanggung jawab"
                        value={
                            record.responsible_employee?.name ??
                            'Belum ditentukan'
                        }
                    />
                    <Detail
                        label="Tanggal pelaporan"
                        value={formatDate(record.reported_date)}
                    />
                    <Detail
                        label="Tenggat"
                        value={formatDate(record.due_date)}
                    />
                    <Detail
                        label="Terlambat"
                        value={record.overdue ? 'Ya' : 'Tidak'}
                    />
                    <Detail label="Dibuat oleh" value={record.creator} />
                    <Detail
                        label="Dibuat"
                        value={formatDate(record.created_at)}
                    />
                    <div className="sm:col-span-2">
                        <Detail
                            label="Deskripsi"
                            value={record.description ?? null}
                        />
                    </div>
                    <div className="sm:col-span-2">
                        <Detail
                            label="Catatan tindak lanjut"
                            value={record.follow_up || 'Belum dicatat'}
                        />
                    </div>
                    <p className="text-xs text-muted-foreground sm:col-span-2">
                        Status adalah pencatatan administratif dan bukan bukti
                        penutupan atau verifikasi resmi.
                    </p>
                </CardContent>
            </Card>
            {canChangeStatus && (
                <Card>
                    <CardHeader>
                        <CardTitle>Perubahan status manual</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={submit}
                            className="flex flex-col gap-3 sm:flex-row sm:items-end"
                        >
                            <label className="block flex-1">
                                <span className="label">Status</span>
                                <select
                                    className="field min-h-10 w-full rounded-md px-3 text-sm"
                                    value={status}
                                    onChange={(e) => {
                                        setStatus(e.target.value);
                                        form.setData('status', e.target.value);
                                    }}
                                >
                                    {statusOptions.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <Button
                                type="submit"
                                disabled={
                                    form.processing || status === record.status
                                }
                            >
                                {form.processing
                                    ? 'Menyimpan…'
                                    : 'Perbarui status'}
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
function Detail({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="min-w-0">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className="mt-1 text-sm break-words whitespace-pre-wrap">
                {value ?? '—'}
            </p>
        </div>
    );
}

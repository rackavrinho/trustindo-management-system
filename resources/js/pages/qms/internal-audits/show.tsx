import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { InternalAuditStatus } from '@/components/qms/internal-audit-status';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatDate } from '@/lib/sales-format';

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
    status: string;
    creator: string;
    created_at: string | null;
    updated_at: string | null;
};
type StatusOption = { value: string; label: string };

export default function ShowInternalAudit({
    record,
    canUpdate,
    canChangeStatus,
    statusOptions,
}: {
    record: AuditValue;
    canUpdate: boolean;
    canChangeStatus: boolean;
    statusOptions: StatusOption[];
}) {
    const statusForm = useForm({ status: record.status });
    const changeStatus = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        statusForm.patch(`/qms/internal-audits/${record.id}/status`);
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title={`Internal Audit ${record.audit_number}`} />
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Link
                    href="/qms/internal-audits"
                    className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden="true" className="size-4" />
                    Kembali ke Internal Audit
                </Link>
                {canUpdate && (
                    <Button asChild variant="outline">
                        <Link href={`/qms/internal-audits/${record.id}/edit`}>
                            <Pencil
                                aria-hidden="true"
                                className="mr-2 size-4"
                            />
                            Edit
                        </Link>
                    </Button>
                )}
            </div>
            <PageTitle
                title={`${record.audit_number} — ${record.title}`}
                description="Status ini merupakan pencatatan administratif dan bukan bukti pemenuhan standar atau sertifikasi."
            />
            <Card>
                <CardHeader>
                    <CardTitle>Informasi audit</CardTitle>
                </CardHeader>
                <CardContent className="grid min-w-0 gap-4 sm:grid-cols-2">
                    <Item label="Nomor audit" value={record.audit_number} />
                    <Item label="Jenis audit" value={record.audit_type} />
                    <Item label="Department" value={record.department.name} />
                    <Item
                        label="Auditor"
                        value={
                            record.auditor
                                ? `${record.auditor.name} · ${record.auditor.department}`
                                : 'Belum ditentukan'
                        }
                    />
                    <Item
                        label="Tanggal audit"
                        value={formatDate(record.scheduled_date)}
                    />
                    <div className="space-y-2">
                        <p className="text-sm text-muted-foreground">
                            Status administratif
                        </p>
                        <InternalAuditStatus status={record.status} />
                    </div>
                    <div className="sm:col-span-2">
                        <Item label="Ruang lingkup" value={record.scope} />
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Pencatatan</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <Item label="Dicatat oleh" value={record.creator} />
                    <Item
                        label="Tanggal dibuat"
                        value={
                            record.created_at
                                ? formatDate(record.created_at)
                                : null
                        }
                    />
                    <Item
                        label="Terakhir diperbarui"
                        value={
                            record.updated_at
                                ? formatDate(record.updated_at)
                                : null
                        }
                    />
                </CardContent>
            </Card>
            {canChangeStatus && (
                <Card>
                    <CardHeader>
                        <CardTitle>Perubahan status manual</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <p className="mb-4 text-sm text-muted-foreground">
                            Status tidak berubah otomatis berdasarkan tanggal.
                            Perubahan dicatat pada audit log aplikasi.
                        </p>
                        <Errors
                            errors={statusForm.errors as Record<string, string>}
                        />
                        <form
                            onSubmit={changeStatus}
                            className="flex flex-col gap-3 sm:flex-row sm:items-end"
                        >
                            <Field label="Status administratif">
                                <select
                                    className="field min-h-10 w-full rounded-md px-3 text-sm sm:w-64"
                                    value={statusForm.data.status}
                                    onChange={(event) =>
                                        statusForm.setData(
                                            'status',
                                            event.target.value,
                                        )
                                    }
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
                            </Field>
                            <Button
                                type="submit"
                                disabled={statusForm.processing}
                            >
                                {statusForm.processing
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

function Item({
    label,
    value,
}: {
    label: string;
    value: string | null | undefined;
}) {
    return (
        <div className="min-w-0">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="font-medium break-words whitespace-pre-wrap">
                {value || '—'}
            </p>
        </div>
    );
}

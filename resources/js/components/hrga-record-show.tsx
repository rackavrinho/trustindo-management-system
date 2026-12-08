import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

export function HrgaRecordShow({
    kind,
    id,
    title,
    description,
    employee,
    employeeNumber,
    department,
    employeeStatus,
    values,
    notes,
    creator,
    createdAt,
    canUpdate,
}: {
    kind: 'attendance' | 'leave';
    id: number;
    title: string;
    description: string;
    employee: string;
    employeeNumber: string | null;
    department: string;
    employeeStatus: string;
    values: { label: string; value: string }[];
    notes: string | null;
    creator: string;
    createdAt: string;
    canUpdate: boolean;
}) {
    const base = kind === 'attendance' ? '/hr-ga/attendance' : '/hr-ga/leave';
    return (
        <div className="min-w-0 space-y-6">
            <Head title={title} />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle title={title} description={description} />
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href={base}>
                            <ArrowLeft className="size-4" />
                            Daftar
                        </Link>
                    </Button>
                    {canUpdate && (
                        <Button asChild>
                            <Link href={`${base}/${id}/edit`}>
                                <Pencil className="size-4" />
                                Koreksi
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2">
                <Detail
                    label="Karyawan"
                    value={`${employee}${employeeNumber ? ` (${employeeNumber})` : ''}`}
                />
                <Detail label="Department" value={department} />
                <Detail
                    label="Status Employee saat ini"
                    value={
                        employeeStatus === 'active' ? 'Aktif' : 'Tidak aktif'
                    }
                />
                {values.map((value) => (
                    <Detail key={value.label} {...value} />
                ))}
                <Detail label="Dicatat oleh" value={creator} />
                <Detail
                    label="Tanggal dibuat"
                    value={new Date(createdAt).toLocaleString('id-ID')}
                />
            </section>
            <section className="panel space-y-2 p-5">
                <h2 className="font-semibold">Catatan administratif</h2>
                <p className="text-sm whitespace-pre-wrap text-muted-foreground">
                    {notes || 'Tidak ada catatan.'}
                </p>
            </section>
        </div>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <span className="text-sm text-muted-foreground">{label}</span>
            <p className="mt-1 font-medium">{value}</p>
        </div>
    );
}

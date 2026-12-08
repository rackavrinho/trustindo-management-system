import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department_id: number;
    department: string;
    position_id: number | null;
    position: string | null;
    employment_status: 'active' | 'inactive';
    join_date: string | null;
    creator: string;
    created_at: string;
    updated_at: string;
};
export default function EmployeeShow({
    employee,
    canUpdate,
    canDeactivate,
    canReactivate,
}: {
    employee: Employee;
    canUpdate: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
}) {
    const transition = (action: 'deactivate' | 'reactivate') => {
        const verb =
            action === 'deactivate' ? 'menonaktifkan' : 'mengaktifkan kembali';
        if (
            window.confirm(
                `Yakin ${verb} Employee Record ini? User Account tidak akan berubah.`,
            )
        )
            router.patch(`/hr-ga/employees/${employee.id}/${action}`);
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title={`Karyawan ${employee.name}`} />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title={employee.name}
                    description="Detail Employee Record. Terpisah dari akun authentication."
                />
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href="/hr-ga/employees">
                            <ArrowLeft className="size-4" />
                            Daftar
                        </Link>
                    </Button>
                    {canUpdate && (
                        <Button asChild>
                            <Link href={`/hr-ga/employees/${employee.id}/edit`}>
                                <Pencil className="size-4" />
                                Ubah
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2">
                <Detail
                    label="Nomor karyawan"
                    value={employee.employee_number ?? '—'}
                />
                <Detail label="Nama" value={employee.name} />
                <Detail label="Department" value={employee.department} />
                <Detail label="Position" value={employee.position ?? '—'} />
                <Detail
                    label="Tanggal mulai kerja"
                    value={employee.join_date ?? '—'}
                />
                <div>
                    <span className="text-sm text-muted-foreground">
                        Status
                    </span>
                    <p className="mt-1">
                        <StatusBadge status={employee.employment_status} />
                    </p>
                </div>
                <Detail label="Dicatat oleh" value={employee.creator} />
                <Detail
                    label="Tanggal dibuat"
                    value={new Date(employee.created_at).toLocaleString(
                        'id-ID',
                    )}
                />
            </section>
            <section className="flex gap-2">
                {employee.employment_status === 'active' && canDeactivate && (
                    <Button
                        variant="destructive"
                        onClick={() => transition('deactivate')}
                    >
                        Nonaktifkan record
                    </Button>
                )}
                {employee.employment_status === 'inactive' && canReactivate && (
                    <Button onClick={() => transition('reactivate')}>
                        Aktifkan kembali
                    </Button>
                )}
            </section>
            <RecordEmpty
                title="Akun aplikasi tidak ditautkan"
                description="Employee Record ini tidak membuat atau menyinkronkan User Account."
            />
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

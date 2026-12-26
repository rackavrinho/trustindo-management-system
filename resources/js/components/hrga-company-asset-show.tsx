import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import type { FormEvent } from 'react';
import { Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Asset = {
    id: number;
    asset_number: string;
    name: string;
    asset_type: string;
    department_id: number;
    department: string;
    custodian_employee_id: number | null;
    custodian: string | null;
    custodian_number: string | null;
    custodian_status: string | null;
    location: string | null;
    status: 'active' | 'inactive';
    notes: string | null;
    creator: string;
    created_at: string;
    updated_at: string;
};
type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department_id: number;
    employment_status: 'active' | 'inactive';
};
export function HrgaCompanyAssetShow({
    asset,
    employees,
    canUpdate,
    canAssign,
    canDeactivate,
    canReactivate,
}: {
    asset: Asset;
    employees: Employee[];
    canUpdate: boolean;
    canAssign: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
}) {
    const assignment = useForm({
        custodian_employee_id: String(asset.custodian_employee_id ?? ''),
    });
    const submitAssignment = (event: FormEvent) => {
        event.preventDefault();
        assignment.transform((data) => ({
            custodian_employee_id: data.custodian_employee_id || null,
        }));
        assignment.patch(`/hr-ga/company-assets/${asset.id}/custodian`, {
            preserveScroll: true,
        });
    };
    const changeStatus = (active: boolean) => {
        if (
            window.confirm(
                `Ubah status administratif barang menjadi ${active ? 'active' : 'inactive'}?`,
            )
        )
            router.patch(
                `/hr-ga/company-assets/${asset.id}/${active ? 'reactivate' : 'deactivate'}`,
                {},
                { preserveScroll: true },
            );
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title={`${asset.asset_number} — Barang Perusahaan`} />
            <div className="flex items-center justify-between">
                <Link
                    href="/hr-ga/company-assets"
                    className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>
                {canUpdate && (
                    <Button asChild variant="outline">
                        <Link href={`/hr-ga/company-assets/${asset.id}/edit`}>
                            <Pencil className="size-4" />
                            Edit atribut
                        </Link>
                    </Button>
                )}
            </div>
            <PageTitle
                title={`${asset.asset_number} — ${asset.name}`}
                description="Status active/inactive adalah status inventaris administratif, bukan keputusan akuntansi atau dokumen serah-terima."
            />
            <Card>
                <CardHeader>
                    <CardTitle>Informasi barang</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <Item label="Nomor inventaris" value={asset.asset_number} />
                    <Item label="Nama" value={asset.name} />
                    <Item label="Jenis" value={asset.asset_type} />
                    <Item label="Department" value={asset.department} />
                    <Item label="Lokasi" value={asset.location} />
                    <Item
                        label="Status administratif"
                        value={
                            asset.status === 'active' ? 'Aktif' : 'Tidak aktif'
                        }
                    />
                    <Item label="Catatan" value={asset.notes} />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Penanggung jawab</CardTitle>
                </CardHeader>
                <CardContent className="space-y-4">
                    <Item
                        label="Employee"
                        value={
                            asset.custodian
                                ? `${asset.custodian}${asset.custodian_number ? ` (${asset.custodian_number})` : ''}`
                                : 'Belum ditentukan'
                        }
                    />
                    <Item
                        label="Status Employee saat ini"
                        value={asset.custodian_status}
                    />
                    {canAssign && (
                        <form
                            onSubmit={submitAssignment}
                            className="flex flex-col gap-3 sm:flex-row sm:items-end"
                        >
                            <Field
                                label="Ubah penanggung jawab"
                                error={assignment.errors.custodian_employee_id}
                            >
                                <select
                                    className="field min-h-10 w-full rounded-md px-3 sm:min-w-80"
                                    value={
                                        assignment.data.custodian_employee_id
                                    }
                                    onChange={(event) =>
                                        assignment.setData(
                                            'custodian_employee_id',
                                            event.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Tanpa penanggung jawab
                                    </option>
                                    {employees.map((employee) => (
                                        <option
                                            key={employee.id}
                                            value={employee.id}
                                        >
                                            {employee.name}
                                            {employee.employee_number
                                                ? ` (${employee.employee_number})`
                                                : ''}
                                            {employee.employment_status ===
                                            'inactive'
                                                ? ' · Nonaktif (histori)'
                                                : ''}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            {assignment.errors.custodian_employee_id && (
                                <p
                                    className="text-sm text-destructive sm:max-w-64"
                                    role="alert"
                                >
                                    {assignment.errors.custodian_employee_id}
                                </p>
                            )}
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={assignment.processing}
                            >
                                Simpan penanggung jawab
                            </Button>
                        </form>
                    )}
                </CardContent>
            </Card>
            <div className="flex flex-wrap gap-2">
                {asset.status === 'active' && canDeactivate && (
                    <Button
                        variant="destructive"
                        onClick={() => changeStatus(false)}
                    >
                        Nonaktifkan barang
                    </Button>
                )}
                {asset.status === 'inactive' && canReactivate && (
                    <Button
                        variant="outline"
                        onClick={() => changeStatus(true)}
                    >
                        Aktifkan kembali
                    </Button>
                )}
            </div>
            <p className="text-xs text-muted-foreground">
                Dicatat oleh {asset.creator} ·{' '}
                {formatJakartaDateTime(asset.created_at)} WIB
            </p>
        </div>
    );
}
function formatJakartaDateTime(value: string): string {
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return 'Waktu tidak tersedia';

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
    }).format(date);
}
function Item({ label, value }: { label: string; value?: string | null }) {
    return (
        <div>
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="font-medium whitespace-pre-wrap">{value || '—'}</p>
        </div>
    );
}

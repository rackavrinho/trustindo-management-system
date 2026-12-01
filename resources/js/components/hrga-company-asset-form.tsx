import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Department = { id: number; name: string };
type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department_id: number;
    department: { name: string };
};
type Asset = {
    id: number;
    asset_number: string;
    name: string;
    asset_type: string;
    department_id: number;
    location: string | null;
    notes: string | null;
};
type Data = {
    submission_token: string;
    asset_number: string;
    name: string;
    asset_type: string;
    department_id: number | null;
    custodian_employee_id: number | null;
    location: string;
    notes: string;
};
export function HrgaCompanyAssetForm({
    mode,
    departments,
    employees = [],
    canAssign = false,
    submissionToken = '',
    asset,
}: {
    mode: 'create' | 'edit';
    departments: Department[];
    employees?: Employee[];
    canAssign?: boolean;
    submissionToken?: string;
    asset?: Asset;
}) {
    const form = useForm<Data>({
        submission_token: submissionToken,
        asset_number: asset?.asset_number ?? '',
        name: asset?.name ?? '',
        asset_type: asset?.asset_type ?? '',
        department_id: asset?.department_id ?? null,
        custodian_employee_id: null,
        location: asset?.location ?? '',
        notes: asset?.notes ?? '',
    });
    const eligibleEmployees = employees.filter(
        (employee) => employee.department_id === form.data.department_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        if (mode === 'create') form.post('/hr-ga/company-assets');
        else form.put(`/hr-ga/company-assets/${asset?.id}`);
    };
    return (
        <div className="mx-auto max-w-3xl space-y-6">
            <Head
                title={`${mode === 'create' ? 'Tambah' : 'Edit'} Barang Perusahaan`}
            />
            <Link
                href="/hr-ga/company-assets"
                className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
            >
                <ArrowLeft className="size-4" />
                Kembali
            </Link>
            <PageTitle
                title={`${mode === 'create' ? 'Tambah' : 'Edit'} Barang Perusahaan`}
                description="Inventaris administratif non-armada; status bukan status pembukuan aset."
            />
            <Errors errors={form.errors} />
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Field
                    label="Nomor inventaris *"
                    error={form.errors.asset_number}
                >
                    <Input
                        required
                        maxLength={50}
                        value={form.data.asset_number}
                        onChange={(event) =>
                            form.setData('asset_number', event.target.value)
                        }
                    />
                    <span className="text-xs text-muted-foreground">
                        Nomor dinormalisasi menjadi huruf kapital dan harus
                        unik.
                    </span>
                </Field>
                <Field label="Nama barang *" error={form.errors.name}>
                    <Input
                        required
                        maxLength={160}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </Field>
                <Field label="Jenis barang *" error={form.errors.asset_type}>
                    <Input
                        required
                        maxLength={100}
                        value={form.data.asset_type}
                        onChange={(event) =>
                            form.setData('asset_type', event.target.value)
                        }
                    />
                </Field>
                <Field label="Department *" error={form.errors.department_id}>
                    <select
                        required
                        className="field min-h-10 w-full rounded-md px-3"
                        value={form.data.department_id ?? ''}
                        onChange={(event) =>
                            form.setData({
                                ...form.data,
                                department_id: event.target.value
                                    ? Number(event.target.value)
                                    : null,
                                custodian_employee_id: null,
                            })
                        }
                    >
                        <option value="">Pilih Department aktif</option>
                        {departments.map((department) => (
                            <option key={department.id} value={department.id}>
                                {department.name}
                            </option>
                        ))}
                    </select>
                </Field>
                {mode === 'create' && canAssign && (
                    <Field
                        label="Penanggung jawab (opsional)"
                        error={form.errors.custodian_employee_id}
                    >
                        <select
                            className="field min-h-10 w-full rounded-md px-3"
                            value={form.data.custodian_employee_id ?? ''}
                            onChange={(event) =>
                                form.setData(
                                    'custodian_employee_id',
                                    event.target.value
                                        ? Number(event.target.value)
                                        : null,
                                )
                            }
                        >
                            <option value="">Belum ditentukan</option>
                            {eligibleEmployees.map((employee) => (
                                <option key={employee.id} value={employee.id}>
                                    {employee.name}
                                    {employee.employee_number
                                        ? ` (${employee.employee_number})`
                                        : ''}
                                </option>
                            ))}
                        </select>
                        <span className="text-xs text-muted-foreground">
                            Hanya Employee aktif pada Department barang.
                            Pengisian tunduk pada permission assignment.
                        </span>
                    </Field>
                )}
                <Field label="Lokasi" error={form.errors.location}>
                    <Input
                        maxLength={160}
                        value={form.data.location}
                        onChange={(event) =>
                            form.setData('location', event.target.value)
                        }
                    />
                </Field>
                <Field label="Catatan administratif" error={form.errors.notes}>
                    <textarea
                        className="field min-h-24 w-full rounded-md p-3"
                        maxLength={3000}
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {mode === 'create'
                            ? 'Simpan Barang'
                            : 'Simpan Perubahan'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

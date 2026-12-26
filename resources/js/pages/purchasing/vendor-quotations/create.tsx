import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Supplier = { id: number; name: string };
type Department = { id: number; name: string; code: string };

function todayInJakarta(): string {
    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).formatToParts(new Date());
    const part = (type: Intl.DateTimeFormatPartTypes) =>
        parts.find((item) => item.type === type)?.value ?? '';

    return `${part('year')}-${part('month')}-${part('day')}`;
}

export default function VendorQuotationCreate({
    suppliers,
    hasSuppliers,
    departmentAssignmentRequired,
    departments,
}: {
    suppliers: Supplier[];
    hasSuppliers: boolean;
    departmentAssignmentRequired: boolean;
    departments: Department[];
}) {
    const form = useForm({
        department_id: '',
        supplier_id: '',
        vendor_reference_number: '',
        quotation_date: todayInJakarta(),
        currency: 'IDR',
        amount: '',
        notes: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (departmentAssignmentRequired) return data;
            const { department_id: _departmentId, ...payload } = data;
            return payload;
        });
        form.post('/purchasing/vendor-quotations');
    };
    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head title="Catat Quotation Vendor" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Quotation Vendor"
                    description="Catat informasi dasar dari dokumen penawaran yang diterima."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/vendor-quotations">
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            {!hasSuppliers ? (
                <section className="panel p-5">
                    <p className="font-medium">Supplier belum tersedia</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Tambahkan Supplier & Vendor terlebih dahulu.
                    </p>
                    <Button asChild className="mt-4">
                        <Link href="/purchasing/suppliers/create">
                            Tambah Supplier
                        </Link>
                    </Button>
                </section>
            ) : (
                <form onSubmit={submit} className="panel space-y-5 p-5">
                    <Errors errors={form.errors} />
                    {departmentAssignmentRequired && (
                        <Field
                            label="Department Purchasing *"
                            error={form.errors.department_id}
                        >
                            <select
                                required
                                className="field w-full"
                                value={form.data.department_id}
                                onChange={(event) =>
                                    form.setData(
                                        'department_id',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">
                                    Pilih Department Purchasing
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
                        </Field>
                    )}
                    <Field
                        label="Supplier/Vendor *"
                        error={form.errors.supplier_id}
                    >
                        <select
                            required
                            className="field w-full"
                            value={form.data.supplier_id}
                            onChange={(event) =>
                                form.setData('supplier_id', event.target.value)
                            }
                        >
                            <option value="">Pilih Supplier</option>
                            {suppliers.map((supplier) => (
                                <option key={supplier.id} value={supplier.id}>
                                    {supplier.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field
                            label="Nomor referensi Vendor"
                            error={form.errors.vendor_reference_number}
                        >
                            <Input
                                maxLength={120}
                                value={form.data.vendor_reference_number}
                                onChange={(event) =>
                                    form.setData(
                                        'vendor_reference_number',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Tanggal penawaran *"
                            error={form.errors.quotation_date}
                        >
                            <Input
                                type="date"
                                required
                                value={form.data.quotation_date}
                                onChange={(event) =>
                                    form.setData(
                                        'quotation_date',
                                        event.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field label="Mata uang *" error={form.errors.currency}>
                            <Input
                                required
                                minLength={3}
                                maxLength={3}
                                value={form.data.currency}
                                onChange={(event) =>
                                    form.setData(
                                        'currency',
                                        event.target.value.toUpperCase(),
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Nominal penawaran *"
                            error={form.errors.amount}
                        >
                            <Input
                                type="number"
                                required
                                min="0.01"
                                step="0.01"
                                value={form.data.amount}
                                onChange={(event) =>
                                    form.setData('amount', event.target.value)
                                }
                            />
                        </Field>
                    </div>
                    <Field label="Catatan" error={form.errors.notes}>
                        <textarea
                            className="field min-h-28 w-full"
                            maxLength={5000}
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                    </Field>
                    <div className="flex justify-end">
                        <Button type="submit" disabled={form.processing}>
                            Simpan Draft
                        </Button>
                    </div>
                </form>
            )}
        </div>
    );
}

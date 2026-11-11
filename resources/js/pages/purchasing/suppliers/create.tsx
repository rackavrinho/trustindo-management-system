import { Head, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { FormEvent } from 'react';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export default function SupplierCreate() {
    const form = useForm({
        name: '',
        contact_person: '',
        email: '',
        phone: '',
        address: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/purchasing/suppliers');
    };
    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head title="Tambah Supplier & Vendor" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Tambah Supplier & Vendor"
                    description="Tambahkan informasi dasar Supplier atau Vendor."
                />
                <Button asChild variant="outline">
                    <a href="/purchasing/suppliers">
                        <ArrowLeft className="size-4" />
                        Kembali
                    </a>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Errors errors={form.errors} />
                <Field label="Nama Supplier/Vendor *" error={form.errors.name}>
                    <Input
                        autoFocus
                        required
                        maxLength={200}
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                    />
                </Field>
                <div className="grid gap-5 sm:grid-cols-2">
                    <Field
                        label="Nama kontak"
                        error={form.errors.contact_person}
                    >
                        <Input
                            maxLength={150}
                            value={form.data.contact_person}
                            onChange={(event) =>
                                form.setData(
                                    'contact_person',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Email" error={form.errors.email}>
                        <Input
                            type="email"
                            maxLength={254}
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Telepon" error={form.errors.phone}>
                        <Input
                            maxLength={50}
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field label="Alamat" error={form.errors.address}>
                    <textarea
                        className="field min-h-28 w-full"
                        maxLength={5000}
                        value={form.data.address}
                        onChange={(event) =>
                            form.setData('address', event.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        Simpan Supplier
                    </Button>
                </div>
            </form>
        </div>
    );
}

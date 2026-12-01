import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field, PageTitle } from '@/components/workspace';

export default function FleetUnitCreate() {
    const form = useForm({ unit_code: '', license_plate: '', unit_name: '' });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/operational/fleet-units');
    };

    return (
        <div className="mx-auto w-full max-w-3xl space-y-6">
            <Head title="Tambah Unit Armada" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Tambah Unit"
                    description="Functional draft. Field Unit belum diverifikasi melalui mockup asli."
                />
                <Button asChild variant="outline">
                    <Link href="/operational/fleet-units">
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel space-y-5 p-5">
                <Field label="Kode Unit *" error={form.errors.unit_code}>
                    <Input
                        autoFocus
                        required
                        maxLength={40}
                        value={form.data.unit_code}
                        onChange={(event) =>
                            form.setData('unit_code', event.target.value)
                        }
                    />
                </Field>
                <Field label="Nomor Polisi *" error={form.errors.license_plate}>
                    <Input
                        required
                        maxLength={20}
                        value={form.data.license_plate}
                        onChange={(event) =>
                            form.setData('license_plate', event.target.value)
                        }
                    />
                </Field>
                <Field
                    label="Nama Unit (opsional)"
                    error={form.errors.unit_name}
                >
                    <Input
                        maxLength={120}
                        value={form.data.unit_name}
                        onChange={(event) =>
                            form.setData('unit_name', event.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Unit'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

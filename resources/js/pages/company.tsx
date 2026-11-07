import { Head, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
type Profile = {
    name: string;
    address: string;
    email: string;
    phone: string;
    website: string;
    tax_id: string;
    registration_id: string;
    logo_url: string;
    version: number;
};
const labels = {
    name: 'Nama perusahaan',
    address: 'Alamat',
    email: 'Email perusahaan',
    phone: 'Telepon',
    website: 'Website',
    tax_id: 'NPWP',
    registration_id: 'NIB',
    logo_url: 'Referensi URL logo (HTTPS)',
};
export default function Company({
    profile,
    canEdit,
}: {
    profile: Profile;
    canEdit: boolean;
}) {
    const form = useForm({
        ...profile,
        ...Object.fromEntries(
            Object.keys(labels).map((key) => [
                key,
                profile[key as keyof typeof labels] ?? '',
            ]),
        ),
    });
    return (
        <>
            <Head title="Profil Perusahaan" />
            <PageTitle
                title="Profil Perusahaan"
                description="Identitas resmi PT Trustindo Abadi Makmur."
            />
            <div className="grid min-w-0 gap-6 lg:grid-cols-[minmax(0,280px)_minmax(0,1fr)]">
                <aside className="panel h-fit p-6">
                    <img
                        src="/brand/trustindo-logo-v2.jpeg"
                        alt="Trustindo Abadi Makmur"
                        className="brand-logo w-full"
                    />
                    <h2 className="mt-6 font-semibold">{profile.name}</h2>
                    <p className="mt-3 text-sm text-muted-foreground">
                        Identitas yang belum diberikan dapat dikosongkan. Logo
                        menggunakan aset resmi perusahaan; URL disimpan sebagai
                        referensi.
                    </p>
                </aside>
                <form
                    className="panel space-y-5 p-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put('/perusahaan/profil', {
                            preserveScroll: true,
                            onSuccess: () =>
                                form.setData('version', form.data.version + 1),
                        });
                    }}
                >
                    <div className="grid gap-5 sm:grid-cols-2">
                        {Object.entries(labels).map(([key, label]) => (
                            <Field key={key} label={label}>
                                {key === 'address' ? (
                                    <textarea
                                        className="field"
                                        disabled={!canEdit}
                                        value={form.data.address}
                                        onChange={(e) =>
                                            form.setData(
                                                'address',
                                                e.target.value,
                                            )
                                        }
                                    />
                                ) : (
                                    <input
                                        className="field"
                                        disabled={!canEdit}
                                        required={key === 'name'}
                                        type={
                                            key === 'email' ? 'email' : 'text'
                                        }
                                        value={
                                            form.data[
                                                key as keyof typeof labels
                                            ]
                                        }
                                        onChange={(e) =>
                                            form.setData(
                                                key as keyof typeof labels,
                                                e.target.value,
                                            )
                                        }
                                    />
                                )}
                            </Field>
                        ))}
                    </div>
                    <Errors errors={form.errors} />
                    {canEdit ? (
                        <Button disabled={form.processing}>
                            Simpan profil
                        </Button>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Profil hanya dapat diubah oleh Super Admin dengan
                            izin pengaturan.
                        </p>
                    )}
                </form>
            </div>
        </>
    );
}

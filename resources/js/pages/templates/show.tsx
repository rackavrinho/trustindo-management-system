import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
import type { Template } from './index';
type Content = { heading: string; introduction: string; footer: string };
type Version = {
    id: number;
    version: number;
    content: Content;
    created_at: string;
};
export default function TemplateShow({
    template,
    versions,
    canEdit,
}: {
    template: Template;
    versions: Version[];
    canEdit: boolean;
}) {
    const form = useForm({
        version: template.version,
        ...(versions[0]?.content ?? {
            heading: template.name,
            introduction: '',
            footer: '',
        }),
    });
    const [selected, setSelected] = useState('draft');
    const preview =
        selected === 'draft'
            ? form.data
            : (versions.find((v) => String(v.version) === selected)?.content ??
              form.data);
    return (
        <>
            <Head title={template.name} />
            <Link
                href="/dokumen/template"
                className="mb-4 inline-block text-sm text-primary"
            >
                ← Semua template
            </Link>
            <PageTitle
                title={template.name}
                description="Simpan perubahan sebagai versi draft baru. Riwayat versi sebelumnya tetap tersimpan."
            />
            <div className="grid gap-6 lg:grid-cols-2">
                <form
                    className="panel space-y-5 p-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(`/dokumen/template/${template.id}`, {
                            preserveScroll: true,
                            onSuccess: () =>
                                form.setData('version', form.data.version + 1),
                        });
                    }}
                >
                    {(['heading', 'introduction', 'footer'] as const).map(
                        (key, i) => (
                            <Field
                                key={key}
                                label={
                                    [
                                        'Judul dokumen',
                                        'Pembuka',
                                        'Catatan penutup',
                                    ][i]
                                }
                            >
                                <textarea
                                    className="field"
                                    rows={key === 'heading' ? 2 : 5}
                                    disabled={!canEdit}
                                    required={key === 'heading'}
                                    value={form.data[key]}
                                    onChange={(e) =>
                                        form.setData(key, e.target.value)
                                    }
                                />
                            </Field>
                        ),
                    )}
                    <Errors errors={form.errors} />
                    {canEdit ? (
                        <Button disabled={form.processing}>
                            Simpan versi baru
                        </Button>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Akses baca saja.
                        </p>
                    )}
                </form>
                <section className="panel p-6">
                    <Field label="Pratinjau versi">
                        <select
                            className="field"
                            value={selected}
                            onChange={(e) => setSelected(e.target.value)}
                        >
                            <option value="draft">Draft saat ini</option>
                            {versions.map((v) => (
                                <option key={v.id} value={v.version}>
                                    Versi {v.version}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <article className="mt-6 space-y-8 border border-border p-6 break-words whitespace-pre-wrap">
                        <img
                            src="/brand/trustindo-logo-v2.jpeg"
                            alt="Trustindo Abadi Makmur"
                            className="w-64"
                        />
                        <h2 className="text-xl font-bold">{preview.heading}</h2>
                        <p>{preview.introduction}</p>
                        <div className="rounded bg-background p-4 text-sm text-muted-foreground">
                            Area data transaksi · belum terintegrasi
                        </div>
                        <p>{preview.footer}</p>
                    </article>
                </section>
            </div>
        </>
    );
}

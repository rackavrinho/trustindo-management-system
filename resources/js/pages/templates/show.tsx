import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Eye, History, Save } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { PageTitle } from '@/components/workspace';
import type { Template } from './index';

type Content = { heading: string; introduction: string; footer: string };
type Version = {
    id: number;
    version: number;
    content: Content;
    created_at: string;
};
type Props = { template: Template; versions: Version[]; canEdit: boolean };
const fields = [
    { key: 'heading', label: 'Judul dokumen', max: 200, rows: 2 },
    { key: 'introduction', label: 'Pembuka', max: 4000, rows: 6 },
    { key: 'footer', label: 'Catatan penutup', max: 2000, rows: 4 },
] as const;

export default function TemplateShow(props: Props) {
    return <TemplateEditor key={props.template.id} {...props} />;
}

function TemplateEditor({ template, versions, canEdit }: Props) {
    const form = useForm({
        version: template.version,
        heading: versions[0]?.content.heading ?? template.name,
        introduction: versions[0]?.content.introduction ?? '',
        footer: versions[0]?.content.footer ?? '',
    });
    const [selected, setSelected] = useState('draft');
    const [saved, setSaved] = useState(false);
    const selectedVersion = versions.find(
        (version) => String(version.version) === selected,
    );
    const preview = selectedVersion?.content ?? form.data;

    return (
        <>
            <Head title={template.name} />
            <Link
                href="/dokumen/template"
                className="mb-4 inline-flex items-center gap-2 rounded text-sm text-primary focus-visible:ring-2 focus-visible:ring-ring"
            >
                <ArrowLeft size={16} aria-hidden="true" /> Semua template
            </Link>
            <PageTitle
                title={template.name}
                description="Kelola isi draft dokumen dan tinjau riwayat versinya sebelum digunakan perusahaan."
            />
            <div className="mb-6 flex flex-wrap items-center gap-3 text-sm">
                <span className="rounded-full border bg-surface px-3 py-1">
                    {template.type}
                </span>
                <span className="text-muted-foreground">
                    {template.version
                        ? `Versi tersimpan: ${template.version}`
                        : 'Belum ada versi tersimpan'}
                </span>
                {!canEdit && (
                    <span className="rounded-full bg-muted px-3 py-1 text-muted-foreground">
                        Akses baca saja
                    </span>
                )}
            </div>
            <div className="grid items-start gap-6 xl:grid-cols-2">
                <form
                    className="panel min-w-0 space-y-5 p-5 sm:p-6"
                    aria-busy={form.processing}
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!canEdit || form.processing) return;
                        setSaved(false);
                        form.put(`/dokumen/template/${template.id}`, {
                            preserveScroll: true,
                            onSuccess: (page) => {
                                const updated = page.props as unknown as Props;
                                const content = updated.versions[0]?.content;
                                const data = {
                                    version: updated.template.version,
                                    heading:
                                        content?.heading ?? form.data.heading,
                                    introduction: content?.introduction ?? '',
                                    footer: content?.footer ?? '',
                                };
                                form.setData(data);
                                form.setDefaults(data);
                                setSelected('draft');
                                setSaved(true);
                            },
                        });
                    }}
                >
                    <div className="border-b pb-4">
                        <h2 className="font-semibold">
                            {canEdit ? 'Editor draft' : 'Isi template'}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {canEdit
                                ? 'Setiap penyimpanan membuat versi baru. Versi sebelumnya tetap tersimpan.'
                                : 'Anda dapat membaca isi dan melihat versi sebelumnya di pratinjau.'}
                        </p>
                    </div>
                    {saved && !form.isDirty && (
                        <p
                            role="status"
                            className="rounded-lg bg-green-600/10 p-3 text-sm text-green-800 dark:text-green-300"
                        >
                            Versi {template.version} berhasil disimpan.
                        </p>
                    )}
                    {fields.map(({ key, label, max, rows }) => (
                        <div key={key} className="grid gap-2">
                            <Label htmlFor={key}>
                                {label}
                                {key === 'heading' && (
                                    <span className="text-muted-foreground">
                                        {' '}
                                        (wajib)
                                    </span>
                                )}
                            </Label>
                            <textarea
                                id={key}
                                name={key}
                                className="field min-h-20 resize-y bg-background text-sm read-only:opacity-80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                rows={rows}
                                readOnly={!canEdit}
                                disabled={form.processing}
                                required={key === 'heading'}
                                maxLength={max}
                                value={form.data[key]}
                                aria-invalid={Boolean(form.errors[key])}
                                aria-describedby={`${key}-count${form.errors[key] ? ` ${key}-error` : ''}`}
                                onChange={(event) => {
                                    form.setData(key, event.target.value);
                                    setSaved(false);
                                }}
                            />
                            <p
                                id={`${key}-count`}
                                className="text-right text-xs text-muted-foreground"
                            >
                                {form.data[key].length} / {max} karakter
                            </p>
                            <InputError
                                id={`${key}-error`}
                                role="alert"
                                message={form.errors[key]}
                            />
                        </div>
                    ))}
                    <InputError role="alert" message={form.errors.version} />
                    {form.errors.version && (
                        <p className="text-sm text-muted-foreground">
                            Salin perubahan Anda sebelum memuat ulang halaman
                            agar draft tidak hilang.
                        </p>
                    )}
                    {canEdit && (
                        <div className="flex flex-wrap items-center gap-3 border-t pt-5">
                            <Button
                                type="submit"
                                disabled={
                                    form.processing ||
                                    (!form.isDirty && template.version > 0)
                                }
                                className="dark:text-[#101529]"
                            >
                                {form.processing ? (
                                    <Spinner />
                                ) : (
                                    <Save size={16} aria-hidden="true" />
                                )}
                                {form.processing
                                    ? 'Sedang menyimpan…'
                                    : 'Simpan versi baru'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.processing || !form.isDirty}
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Buang perubahan yang belum disimpan?',
                                        )
                                    ) {
                                        form.reset();
                                        form.clearErrors();
                                        setSaved(false);
                                    }
                                }}
                            >
                                Batalkan perubahan
                            </Button>
                            <p
                                role="status"
                                className="w-full text-xs text-muted-foreground"
                            >
                                {form.isDirty
                                    ? 'Ada perubahan yang belum disimpan. Simpan sebelum meninggalkan halaman.'
                                    : 'Tidak ada perubahan yang belum disimpan.'}
                            </p>
                        </div>
                    )}
                </form>
                <section
                    className="panel min-w-0 p-5 sm:p-6"
                    aria-labelledby="preview-title"
                >
                    <h2
                        id="preview-title"
                        className="mb-4 flex items-center gap-2 font-semibold"
                    >
                        <Eye size={18} aria-hidden="true" /> Pratinjau dokumen
                    </h2>
                    <Label htmlFor="preview-version">
                        Versi yang ditampilkan
                    </Label>
                    <select
                        id="preview-version"
                        className="field mt-2 bg-surface text-sm"
                        value={selected}
                        onChange={(event) => setSelected(event.target.value)}
                    >
                        <option value="draft">
                            {canEdit ? 'Draft kerja saat ini' : 'Isi saat ini'}
                        </option>
                        {versions.map((version) => (
                            <option key={version.id} value={version.version}>
                                Versi {version.version}
                            </option>
                        ))}
                    </select>
                    <p className="mt-3 text-xs text-muted-foreground">
                        {selectedVersion
                            ? `Menampilkan versi ${selectedVersion.version}. Editor draft tidak berubah.`
                            : 'Pratinjau mengikuti isi kolom di samping.'}
                    </p>
                    <article className="mt-5 space-y-7 rounded-lg border border-border bg-card p-5 text-card-foreground shadow-sm sm:p-8">
                        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-divider pb-5">
                            <img
                                src="/brand/trustindo-logo-v2.jpeg"
                                alt="Trustindo Abadi Makmur"
                                className="h-auto w-56 max-w-full"
                            />
                            <span className="text-xs font-semibold tracking-widest text-muted-foreground">
                                DRAFT
                            </span>
                        </div>
                        <h3 className="text-xl font-bold [overflow-wrap:anywhere] whitespace-pre-wrap">
                            {preview.heading || 'Judul dokumen'}
                        </h3>
                        <p className="text-sm leading-relaxed [overflow-wrap:anywhere] whitespace-pre-wrap">
                            {preview.introduction || 'Pembuka belum diisi.'}
                        </p>
                        <div className="rounded-lg border border-dashed border-border bg-muted p-5 text-center text-sm text-muted-foreground">
                            Area data transaksi
                            <br />
                            <span className="text-xs">
                                Belum terhubung ke transaksi perusahaan
                            </span>
                        </div>
                        <p className="border-t border-divider pt-5 text-sm leading-relaxed [overflow-wrap:anywhere] whitespace-pre-wrap">
                            {preview.footer || 'Catatan penutup belum diisi.'}
                        </p>
                    </article>
                    <p className="mt-4 text-xs leading-relaxed text-muted-foreground">
                        Pratinjau isi draft, bukan dokumen final. Penomoran,
                        data transaksi, dan ekspor PDF belum tersedia.
                    </p>
                    <div className="mt-6 border-t pt-5">
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <History size={16} aria-hidden="true" /> Riwayat
                            versi
                        </h3>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {versions.length
                                ? `${versions.length} versi tersimpan. Pilih versi melalui menu pratinjau.`
                                : 'Belum ada riwayat. Versi pertama muncul setelah draft disimpan.'}
                        </p>
                    </div>
                </section>
            </div>
        </>
    );
}

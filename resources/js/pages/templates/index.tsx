import { Head, Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageTitle } from '@/components/workspace';
export type Template = {
    id: number;
    name: string;
    type: string;
    version: number;
};
export default function Templates({
    templates,
    canEdit,
}: {
    templates: Template[];
    canEdit: boolean;
}) {
    const [search, setSearch] = useState('');
    const [type, setType] = useState('all');
    const filtered = templates.filter(
        (template) =>
            (type === 'all' || template.type === type) &&
            `${template.name} ${template.type}`
                .toLocaleLowerCase('id-ID')
                .includes(search.trim().toLocaleLowerCase('id-ID')),
    );
    return (
        <>
            <Head title="Template Dokumen" />
            <PageTitle
                title="Template Dokumen"
                description="Kelola draft Quotation, PO, Invoice, BAST, dan QMS."
            />
            <p className="mb-6 text-sm text-muted-foreground">
                Template masih berupa draft untuk validasi. Penomoran, data
                transaksi, dan ekspor PDF belum tersedia.
            </p>
            <div className="panel mb-6 grid gap-4 p-5 sm:grid-cols-[1fr_200px]">
                <div className="grid gap-2">
                    <Label htmlFor="template-search">Cari template</Label>
                    <Input
                        id="template-search"
                        type="search"
                        placeholder="Cari nama atau jenis dokumen…"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="template-type">Jenis dokumen</Label>
                    <select
                        id="template-type"
                        className="field bg-surface text-sm"
                        value={type}
                        onChange={(event) => setType(event.target.value)}
                    >
                        <option value="all">Semua jenis</option>
                        {[
                            ...new Set(
                                templates.map((template) => template.type),
                            ),
                        ].map((value) => (
                            <option key={value} value={value}>
                                {value}
                            </option>
                        ))}
                    </select>
                </div>
            </div>
            <div className="mb-4 flex flex-wrap justify-between gap-2 text-sm text-muted-foreground">
                <p role="status">
                    {filtered.length} dari {templates.length} template
                </p>
                <p>
                    {canEdit
                        ? 'Anda dapat mengedit dan menyimpan versi baru.'
                        : 'Akses baca saja — lihat template dan riwayat versi.'}
                </p>
            </div>
            <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                {filtered.map((t) => (
                    <Link
                        key={t.id}
                        href={`/dokumen/template/${t.id}`}
                        className="panel min-w-0 p-6 transition hover:border-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <FileText className="text-primary" />
                        <p className="mt-4 text-xs font-semibold tracking-wide text-muted-foreground">
                            {t.type}
                        </p>
                        <h2 className="mt-2 font-semibold break-words">
                            {t.name}
                        </h2>
                        <p className="mt-2 text-sm text-muted-foreground">
                            {t.version
                                ? `Draft versi ${t.version}`
                                : 'Belum memiliki draft'}
                        </p>
                        <p className="mt-5 text-sm text-primary">
                            Buka template →
                        </p>
                    </Link>
                ))}
            </div>
            {filtered.length === 0 && (
                <div className="panel p-10 text-center">
                    <FileText
                        aria-hidden="true"
                        className="mx-auto mb-4 text-muted-foreground"
                    />
                    <h2 className="font-semibold">
                        {templates.length
                            ? 'Template tidak ditemukan'
                            : 'Belum ada template dokumen'}
                    </h2>
                    <p className="mt-2 text-sm text-muted-foreground">
                        {templates.length
                            ? 'Coba kata pencarian atau jenis dokumen lain.'
                            : 'Hubungi administrator untuk menyiapkan daftar template perusahaan.'}
                    </p>
                    {templates.length > 0 && (
                        <Button
                            variant="outline"
                            className="mt-4"
                            onClick={() => {
                                setSearch('');
                                setType('all');
                            }}
                        >
                            Hapus filter
                        </Button>
                    )}
                </div>
            )}
        </>
    );
}

import { Head, Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { PageTitle } from '@/components/workspace';
export type Template = {
    id: number;
    name: string;
    type: string;
    version: number;
};
export default function Templates({ templates }: { templates: Template[] }) {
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
            <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                {templates.map((t) => (
                    <Link
                        key={t.id}
                        href={`/dokumen/template/${t.id}`}
                        prefetch="hover"
                        className="panel p-6 transition hover:border-primary"
                    >
                        <FileText className="text-primary" />
                        <h2 className="mt-5 font-semibold">{t.name}</h2>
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
        </>
    );
}

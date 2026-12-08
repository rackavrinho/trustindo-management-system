import { Head, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

export type CompanyDocumentProfile = {
    name: string;
    address: string | null;
    email: string | null;
    phone: string | null;
    logoUrl: string;
};

export function PrintDocumentLayout({
    title,
    company,
    backHref,
    children,
}: {
    title: string;
    company: CompanyDocumentProfile;
    backHref: string;
    children: ReactNode;
}) {
    return (
        <div className="document-print-page">
            <Head title={`${title} · Preview`} />
            <div className="document-print-toolbar no-print">
                <Button asChild variant="outline">
                    <Link href={backHref}>Kembali</Link>
                </Button>
                <Button onClick={() => window.print()}>Print</Button>
                <span className="text-sm text-muted-foreground">
                    Gunakan dialog browser untuk mencetak atau menyimpan PDF.
                </span>
            </div>
            <article className="document-print-sheet">
                <header className="document-print-header">
                    <img src={company.logoUrl} alt="Logo Trustindo" />
                    <div>
                        <h1>{company.name}</h1>
                        {company.address && <p>{company.address}</p>}
                        {(company.email || company.phone) && (
                            <p>
                                {[company.email, company.phone]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        )}
                    </div>
                </header>
                {children}
                <footer className="document-print-footer">
                    PREVIEW — bukan dokumen yang diterbitkan secara resmi.
                </footer>
            </article>
        </div>
    );
}

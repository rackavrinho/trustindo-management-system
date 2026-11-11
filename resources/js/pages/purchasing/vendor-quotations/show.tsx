import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Quotation = {
    id: number;
    quotation_uuid: string;
    supplier_name: string;
    vendor_reference_number: string | null;
    quotation_date: string;
    currency: string;
    amount: string;
    notes: string | null;
    creator: string | null;
    department: string | null;
    status: string;
    created_at: string;
};
export default function VendorQuotationShow({
    quotation,
}: {
    quotation: Quotation;
}) {
    const rows = [
        ['Supplier/Vendor', quotation.supplier_name],
        ['Nomor referensi Vendor', quotation.vendor_reference_number],
        ['Tanggal penawaran', formatDate(quotation.quotation_date)],
        ['Nominal', formatMoney(quotation.amount, quotation.currency)],
        ['Catatan', quotation.notes],
        ['Status', 'Draft'],
        ['Dicatat oleh', quotation.creator],
        ['Departemen', quotation.department],
        ['ID pencatatan', quotation.quotation_uuid],
        ['Tanggal pencatatan', formatDate(quotation.created_at)],
    ] as const;
    return (
        <div className="space-y-6">
            <Head title={`Quotation Vendor · ${quotation.supplier_name}`} />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Quotation Vendor"
                    description={quotation.supplier_name}
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/vendor-quotations">Kembali</Link>
                </Button>
            </div>
            <section className="panel divide-y divide-divider">
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="grid gap-1 p-4 sm:grid-cols-[220px_1fr] sm:gap-4"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value || '—'}</dd>
                    </div>
                ))}
            </section>
        </div>
    );
}

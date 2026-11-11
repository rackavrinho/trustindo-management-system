import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate, formatMoney } from '@/lib/sales-format';

type Invoice = {
    id: number;
    invoice_uuid: string;
    vendor_name: string;
    vendor_invoice_number: string;
    invoice_date: string;
    amount: string;
    currency: string;
    description: string | null;
    requester: string | null;
    department: string | null;
    status: string;
    created_at: string;
};

export default function PurchasingVendorInvoiceShow({
    vendorInvoice,
}: {
    vendorInvoice: Invoice;
}) {
    const rows = [
        ['Vendor (snapshot historis)', vendorInvoice.vendor_name],
        ['Nomor Invoice Vendor', vendorInvoice.vendor_invoice_number],
        ['Tanggal Invoice', formatDate(vendorInvoice.invoice_date)],
        ['Nominal', formatMoney(vendorInvoice.amount, vendorInvoice.currency)],
        ['Deskripsi', vendorInvoice.description],
        ['Status Accounting', 'Draft'],
        ['Dicatat oleh', vendorInvoice.requester],
        ['Departemen pencatat', vendorInvoice.department],
        ['ID internal', vendorInvoice.invoice_uuid],
        ['Tanggal pencatatan', formatDate(vendorInvoice.created_at)],
    ] as const;

    return (
        <div className="space-y-6">
            <Head title="Detail Invoice Vendor" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Invoice Vendor"
                    description="Informasi read-only dari Accounting."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/vendor-invoices">Kembali</Link>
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

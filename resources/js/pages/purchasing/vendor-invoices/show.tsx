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
    vendor_purchase_orders?: {
        id: number;
        purchase_order_uuid: string;
        supplier_name_snapshot: string;
        status: string;
    }[];
    goods_receipts?: { id: number; receipt_uuid: string; status: string }[];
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
                    description="Invoice Vendor draft pada tabel bersama."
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
            <section className="panel space-y-3 p-5">
                <h2 className="font-semibold">Dokumen referensi</h2>
                <div>
                    <p className="text-sm font-medium">Vendor PO</p>
                    {vendorInvoice.vendor_purchase_orders?.length ? (
                        vendorInvoice.vendor_purchase_orders.map((po) => (
                            <p
                                key={po.id}
                                className="text-sm text-muted-foreground"
                            >
                                {po.purchase_order_uuid} · {po.status}
                            </p>
                        ))
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada referensi.
                        </p>
                    )}
                </div>
                <div>
                    <p className="text-sm font-medium">Goods Receipt</p>
                    {vendorInvoice.goods_receipts?.length ? (
                        vendorInvoice.goods_receipts.map((gr) => (
                            <p
                                key={gr.id}
                                className="text-sm text-muted-foreground"
                            >
                                {gr.receipt_uuid} · Draft sementara, bukan bukti
                                resmi
                            </p>
                        ))
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada referensi.
                        </p>
                    )}
                </div>
            </section>
        </div>
    );
}

import { Head, Link } from '@inertiajs/react';
import { StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type VendorInvoice = {
    invoice_uuid: string;
    vendor_name: string;
    vendor_invoice_number: string;
    invoice_date: string;
    amount: string;
    currency: string;
    requester_name_snapshot: string;
    department_name_snapshot: string;
    department_code_snapshot: string;
    description: string | null;
    status: string;
    created_at: string;
    vendor_purchase_orders?: {
        id: number;
        purchase_order_uuid: string;
        status: string;
    }[];
    goods_receipts?: { id: number; receipt_uuid: string; status: string }[];
};
function amount(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function VendorInvoiceShow({
    vendorInvoice: invoice,
}: {
    vendorInvoice: VendorInvoice;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Invoice Vendor" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Invoice Vendor"
                    description={invoice.invoice_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/vendor-invoices">
                        Daftar Invoice Vendor
                    </Link>
                </Button>
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">Vendor</p>
                    <p className="mt-1 font-semibold">{invoice.vendor_name}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Nomor Invoice
                    </p>
                    <p className="mt-1">{invoice.vendor_invoice_number}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal Invoice
                    </p>
                    <p className="mt-1">{formatDate(invoice.invoice_date)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <div className="mt-1">
                        <StatusBadge status={invoice.status} />
                    </div>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Belum diverifikasi, disetujui, diterbitkan, atau
                        dibayar.
                    </p>
                </div>
            </section>
            <section className="panel space-y-3 p-5">
                <h2 className="font-semibold">Dokumen referensi</h2>
                <div>
                    <p className="text-sm font-medium">Vendor PO</p>
                    {invoice.vendor_purchase_orders?.length ? (
                        invoice.vendor_purchase_orders.map((po) => (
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
                    {invoice.goods_receipts?.length ? (
                        invoice.goods_receipts.map((gr) => (
                            <p
                                key={gr.id}
                                className="text-sm text-muted-foreground"
                            >
                                {gr.receipt_uuid} · {gr.status}
                            </p>
                        ))
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada referensi.
                        </p>
                    )}
                </div>
            </section>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2">
                <div>
                    <p className="text-xs text-muted-foreground">Nominal</p>
                    <p className="mt-1 text-lg font-bold">
                        {invoice.currency} {amount(invoice.amount)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Dicatat oleh
                    </p>
                    <p className="mt-1">
                        {invoice.requester_name_snapshot} ·{' '}
                        {invoice.department_name_snapshot} (
                        {invoice.department_code_snapshot})
                    </p>
                </div>
                <div className="sm:col-span-2">
                    <p className="text-xs text-muted-foreground">
                        Deskripsi / catatan
                    </p>
                    <p className="mt-1 whitespace-pre-wrap">
                        {invoice.description || '—'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal dicatat
                    </p>
                    <p className="mt-1">{formatDate(invoice.created_at)}</p>
                </div>
            </section>
            <p className="text-sm text-muted-foreground">
                Pencatatan ini tidak membuat pembayaran, jurnal, atau perubahan
                saldo.
            </p>
        </div>
    );
}

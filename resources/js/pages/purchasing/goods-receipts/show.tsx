import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Item = {
    id: number;
    description: string;
    unit: string;
    ordered_quantity: string | null;
    recorded_quantity: string;
};
type Receipt = {
    id: number;
    receipt_uuid: string;
    purchase_order_uuid: string;
    purchase_order_status: string;
    supplier_name: string;
    recorded_date: string;
    source_reference: string | null;
    notes: string | null;
    creator: string;
    department: string;
    status: string;
    created_at: string;
    items: Item[];
};
export default function GoodsReceiptShow({ receipt }: { receipt: Receipt }) {
    return (
        <div className="space-y-6">
            <Head title="Detail Draft Penerimaan" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Draft Catatan Penerimaan"
                    description="Sementara dan belum diverifikasi. Bukan bukti penerimaan resmi dan tidak mengubah stok."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/goods-receipts">Kembali</Link>
                </Button>
            </div>
            <section className="rounded-lg border border-amber-500/40 bg-amber-500/5 p-4 text-sm">
                <p className="font-semibold">
                    Draft · sementara · belum diverifikasi
                </p>
                <p className="mt-1 text-muted-foreground">
                    {receipt.purchase_order_status === 'released'
                        ? 'Referensi PO telah released. Kuantitas berikut masih berupa catatan draft dan tidak menyatakan barang telah diterima atau PO diselesaikan.'
                        : 'Referensi PO masih berstatus draft (legacy). Catatan historis ini dipertahankan; kuantitasnya tidak menyatakan barang diterima atau PO diselesaikan.'}
                </p>
            </section>
            <section className="panel divide-y divide-divider">
                {[
                    ['ID catatan', receipt.receipt_uuid],
                    ['Referensi Vendor PO', receipt.purchase_order_uuid],
                    ['Supplier', receipt.supplier_name],
                    ['Tanggal pencatatan', formatDate(receipt.recorded_date)],
                    ['Referensi sumber', receipt.source_reference],
                    ['Catatan', receipt.notes],
                    ['Pembuat', receipt.creator],
                    ['Departemen', receipt.department],
                    ['Status', 'Draft · sementara · belum diverifikasi'],
                    ['Tanggal dibuat', formatDate(receipt.created_at)],
                ].map(([label, value]) => (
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
            <section className="panel p-4 sm:p-5">
                <h2 className="mb-2 font-semibold">
                    Rincian catatan sementara
                </h2>
                <p className="mb-4 text-sm text-muted-foreground">
                    Kuantitas pesanan ditampilkan sebagai pembanding. Selisih
                    belum diverifikasi.
                </p>
                <div
                    className="overflow-x-auto"
                    role="region"
                    aria-label="Rincian item draft penerimaan"
                    tabIndex={0}
                >
                    <table className="w-full min-w-[650px] text-left text-sm">
                        <thead>
                            <tr className="text-muted-foreground">
                                <th className="p-3">Item PO</th>
                                <th className="p-3">Satuan</th>
                                <th className="p-3">Kuantitas pesanan</th>
                                <th className="p-3">
                                    Kuantitas catatan sementara
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {receipt.items.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-t border-divider"
                                >
                                    <td className="p-3">{item.description}</td>
                                    <td className="p-3">{item.unit}</td>
                                    <td className="p-3">
                                        {item.ordered_quantity ?? '—'}
                                    </td>
                                    <td className="p-3 font-semibold">
                                        {item.recorded_quantity}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    );
}

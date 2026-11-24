import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type PurchaseOrder = {
    id: number;
    supplier_id: number;
    purchase_order_uuid: string;
    supplier_name_snapshot: string;
};
type Supplier = { id: number; name: string };
type GoodsReceipt = {
    id: number;
    receipt_uuid: string;
    purchase_order_id: number;
    status: string;
};
export default function PurchasingVendorInvoiceCreate({
    today,
    purchaseOrders,
    goodsReceipts,
    suppliers,
}: {
    today: string;
    purchaseOrders: PurchaseOrder[];
    goodsReceipts: GoodsReceipt[];
    suppliers: Supplier[];
}) {
    const form = useForm({
        supplier_id: '',
        vendor_invoice_number: '',
        invoice_date: today,
        amount: '',
        currency: '',
        description: '',
        vendor_purchase_order_ids: [] as number[],
        goods_receipt_ids: [] as number[],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/purchasing/vendor-invoices', { preserveScroll: true });
    };
    const toggle = (
        key: 'vendor_purchase_order_ids' | 'goods_receipt_ids',
        id: number,
    ) =>
        form.setData(
            key,
            form.data[key].includes(id)
                ? form.data[key].filter((value) => value !== id)
                : [...form.data[key], id],
        );
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat Invoice Vendor" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Invoice Vendor"
                    description="Draft dicatat pada tabel Invoice Vendor bersama. Referensi PO/GR bersifat manual."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/vendor-invoices">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Supplier" error={form.errors.supplier_id}>
                        <select
                            required
                            className="field w-full"
                            value={form.data.supplier_id}
                            onChange={(e) => {
                                form.setData('supplier_id', e.target.value);
                                form.setData('vendor_purchase_order_ids', []);
                                form.setData('goods_receipt_ids', []);
                            }}
                        >
                            <option value="">Pilih Supplier</option>
                            {suppliers.map((supplier) => (
                                <option key={supplier.id} value={supplier.id}>
                                    {supplier.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label="Nomor Invoice Vendor"
                        error={form.errors.vendor_invoice_number}
                    >
                        <input
                            required
                            maxLength={120}
                            className="field w-full"
                            value={form.data.vendor_invoice_number}
                            onChange={(e) =>
                                form.setData(
                                    'vendor_invoice_number',
                                    e.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Tanggal Invoice"
                        error={form.errors.invoice_date}
                    >
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.invoice_date}
                            onChange={(e) =>
                                form.setData('invoice_date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Nominal" error={form.errors.amount}>
                        <input
                            required
                            inputMode="decimal"
                            className="field w-full"
                            value={form.data.amount}
                            onChange={(e) =>
                                form.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Mata uang" error={form.errors.currency}>
                        <input
                            required
                            minLength={3}
                            maxLength={3}
                            className="field w-full uppercase"
                            value={form.data.currency}
                            onChange={(e) =>
                                form.setData(
                                    'currency',
                                    e.target.value.toUpperCase(),
                                )
                            }
                        />
                    </Field>
                </div>
                <fieldset className="space-y-2">
                    <legend className="label">
                        Vendor PO released (opsional)
                    </legend>
                    {purchaseOrders
                        .filter(
                            (po) =>
                                String(po.supplier_id) ===
                                form.data.supplier_id,
                        )
                        .map((po) => (
                            <label key={po.id} className="flex gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.vendor_purchase_order_ids.includes(
                                        po.id,
                                    )}
                                    onChange={() =>
                                        toggle(
                                            'vendor_purchase_order_ids',
                                            po.id,
                                        )
                                    }
                                />
                                {po.purchase_order_uuid} ·{' '}
                                {po.supplier_name_snapshot}
                            </label>
                        ))}
                    {purchaseOrders.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada PO released dalam scope Anda.
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        Nominal, mata uang, item, dan snapshot PO tidak disalin.
                    </p>
                </fieldset>
                <fieldset className="space-y-2">
                    <legend className="label">
                        Goods Receipt draft (opsional; bukan bukti penerimaan
                        resmi)
                    </legend>
                    {goodsReceipts
                        .filter((gr) =>
                            form.data.vendor_purchase_order_ids.includes(
                                gr.purchase_order_id,
                            ),
                        )
                        .map((gr) => (
                            <label key={gr.id} className="flex gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={form.data.goods_receipt_ids.includes(
                                        gr.id,
                                    )}
                                    onChange={() =>
                                        toggle('goods_receipt_ids', gr.id)
                                    }
                                />
                                {gr.receipt_uuid} · Draft
                            </label>
                        ))}
                    <p className="text-xs text-muted-foreground">
                        Pilih PO yang sesuai terlebih dahulu. Referensi GR hanya
                        menunjukkan catatan draft.
                    </p>
                </fieldset>
                <Field
                    label="Deskripsi / catatan (opsional)"
                    error={form.errors.description}
                >
                    <textarea
                        maxLength={4000}
                        rows={3}
                        className="field w-full"
                        value={form.data.description}
                        onChange={(e) =>
                            form.setData('description', e.target.value)
                        }
                    />
                </Field>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Draft'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

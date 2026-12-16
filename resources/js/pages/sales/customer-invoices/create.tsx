import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
import { formatMoney } from '@/lib/sales-format';
type PurchaseOrder = {
    id: number;
    external_po_number: string;
    customer_id: number;
    customer: string;
    currency: string;
    order_amount: string;
};
type OperationalReconciliation = {
    id: number;
    reconciliation_uuid: string;
    customer_id: number;
};
type Props = {
    purchaseOrders: PurchaseOrder[];
    today: string;
    operationalReconciliations: OperationalReconciliation[];
};
export default function CustomerInvoiceCreate({
    purchaseOrders,
    today,
    operationalReconciliations,
}: Props) {
    const form = useForm({
        customer_purchase_order_id: '',
        customer_id: '',
        draft_date: today,
        currency: '',
        operational_reconciliation_ids: [] as string[],
    });
    const selected = purchaseOrders.find(
        (po) => String(po.id) === form.data.customer_purchase_order_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/customer-invoices', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Buat Draft Invoice" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Buat Draft Invoice"
                    description="Nominal dan mata uang disalin sebagai referensi dari PO yang dapat Anda akses."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/customer-invoices">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <Field
                    label="PO Customer"
                    error={form.errors.customer_purchase_order_id}
                >
                    <select
                        required
                        className="field w-full"
                        value={form.data.customer_purchase_order_id}
                        onChange={(event) => {
                            const po = purchaseOrders.find(
                                (item) =>
                                    String(item.id) === event.target.value,
                            );
                            form.setData({
                                ...form.data,
                                customer_purchase_order_id: event.target.value,
                                customer_id: po ? String(po.customer_id) : '',
                                currency: po?.currency ?? '',
                            });
                        }}
                    >
                        <option value="">Pilih PO</option>
                        {purchaseOrders.map((po) => (
                            <option key={po.id} value={po.id}>
                                {po.external_po_number} · {po.customer} ·{' '}
                                {formatMoney(po.order_amount, po.currency)}
                            </option>
                        ))}
                    </select>
                    {!purchaseOrders.length && (
                        <span className="text-xs text-muted-foreground">
                            Tidak ada PO yang memenuhi syarat. PO harus memiliki
                            bukti pengiriman recorded yang sesuai dan belum
                            digunakan oleh Customer Invoice.
                        </span>
                    )}
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Customer" error={form.errors.customer_id}>
                        <input
                            readOnly
                            className="field w-full"
                            value={selected?.customer ?? ''}
                        />
                    </Field>
                    <Field label="Tanggal draft" error={form.errors.draft_date}>
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.draft_date}
                            onChange={(event) =>
                                form.setData('draft_date', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Mata uang" error={form.errors.currency}>
                        <input
                            readOnly
                            className="field w-full"
                            value={selected?.currency ?? ''}
                        />
                    </Field>
                    <Field label="Nominal referensi PO">
                        <input
                            readOnly
                            className="field w-full"
                            value={
                                selected
                                    ? formatMoney(
                                          selected.order_amount,
                                          selected.currency,
                                      )
                                    : ''
                            }
                        />
                    </Field>
                </div>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Nominal PO hanya referensi awal. Draft tidak menilai
                    kelayakan tagih dan tidak menerbitkan Invoice.
                </p>
                {!!operationalReconciliations.length && (
                    <Field
                        label="Referensi Rekonsil Operational (opsional)"
                        error={form.errors.operational_reconciliation_ids}
                    >
                        <select
                            multiple
                            className="field w-full"
                            value={form.data.operational_reconciliation_ids}
                            onChange={(event) =>
                                form.setData(
                                    'operational_reconciliation_ids',
                                    Array.from(
                                        event.target.selectedOptions,
                                        (option) => option.value,
                                    ),
                                )
                            }
                        >
                            {operationalReconciliations
                                .filter(
                                    (item) =>
                                        !selected ||
                                        item.customer_id ===
                                            selected.customer_id,
                                )
                                .map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.reconciliation_uuid}
                                    </option>
                                ))}
                        </select>
                        <span className="text-xs text-muted-foreground">
                            Referensi tidak mengubah nominal, item, mata uang,
                            atau status draft.
                        </span>
                    </Field>
                )}
                <div className="flex justify-end">
                    <Button disabled={form.processing || !selected}>
                        Simpan Draft Invoice
                    </Button>
                </div>
            </form>
        </div>
    );
}

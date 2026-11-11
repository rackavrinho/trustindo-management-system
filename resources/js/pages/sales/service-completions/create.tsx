import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
type PurchaseOrder = {
    id: number;
    external_po_number: string;
    customer_id: number;
    customer: string;
};
type Props = { purchaseOrders: PurchaseOrder[]; today: string };
export default function ServiceCompletionCreate({
    purchaseOrders,
    today,
}: Props) {
    const form = useForm({
        customer_purchase_order_id: '',
        customer_id: '',
        completion_date: today,
        service_description: '',
        work_location: '',
        recipient_name: '',
        notes: '',
    });
    const selected = purchaseOrders.find(
        (po) => String(po.id) === form.data.customer_purchase_order_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/sales/service-completions', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat Penyelesaian Jasa" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Penyelesaian Jasa"
                    description="Simpan bukti internal penyelesaian pekerjaan yang terkait dengan PO."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/service-completions">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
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
                                    customer_purchase_order_id:
                                        event.target.value,
                                    customer_id: po
                                        ? String(po.customer_id)
                                        : '',
                                });
                            }}
                        >
                            <option value="">Pilih PO</option>
                            {purchaseOrders.map((po) => (
                                <option key={po.id} value={po.id}>
                                    {po.external_po_number} · {po.customer}
                                </option>
                            ))}
                        </select>
                        {!purchaseOrders.length && (
                            <span className="text-xs text-muted-foreground">
                                Tidak ada PO dalam scope Anda.
                            </span>
                        )}
                    </Field>
                    <Field label="Customer" error={form.errors.customer_id}>
                        <input
                            readOnly
                            className="field w-full"
                            value={selected?.customer ?? ''}
                        />
                    </Field>
                    <Field
                        label="Tanggal pekerjaan selesai"
                        error={form.errors.completion_date}
                    >
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.completion_date}
                            onChange={(event) =>
                                form.setData(
                                    'completion_date',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Lokasi pekerjaan"
                        error={form.errors.work_location}
                    >
                        <input
                            className="field w-full"
                            value={form.data.work_location}
                            onChange={(event) =>
                                form.setData(
                                    'work_location',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Nama penerima"
                        error={form.errors.recipient_name}
                    >
                        <input
                            className="field w-full"
                            value={form.data.recipient_name}
                            onChange={(event) =>
                                form.setData(
                                    'recipient_name',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>
                <Field
                    label="Uraian pekerjaan"
                    error={form.errors.service_description}
                >
                    <textarea
                        required
                        rows={5}
                        maxLength={5000}
                        className="field w-full"
                        value={form.data.service_description}
                        onChange={(event) =>
                            form.setData(
                                'service_description',
                                event.target.value,
                            )
                        }
                    />
                </Field>
                <Field label="Catatan" error={form.errors.notes}>
                    <textarea
                        rows={3}
                        className="field w-full"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Status awal recorded. Catatan ini tidak menyatakan
                    penerimaan atau persetujuan Customer.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing || !selected}>
                        Simpan Catatan
                    </Button>
                </div>
            </form>
        </div>
    );
}

import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type VendorInvoiceOption = {
    id: number;
    invoice_uuid: string;
    vendor_name: string;
    vendor_invoice_number: string;
    amount: string;
    currency: string;
    status: string;
};
export default function PaymentRequestCreate({
    today,
    vendorInvoices = [],
}: {
    today: string;
    vendorInvoices?: VendorInvoiceOption[];
}) {
    const form = useForm({
        payment_purpose: '',
        recipient: '',
        amount: '',
        currency: '',
        requested_at: today,
        notes: '',
        vendor_invoice_ids: [] as number[],
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/accounting/payment-requests', { preserveScroll: true });
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Buat Payment Request" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Buat Payment Request"
                    description="Simpan permintaan sebagai draft. Belum ada transfer, approval, atau perubahan saldo."
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/payment-requests">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Tujuan pembayaran"
                        error={form.errors.payment_purpose}
                    >
                        <input
                            required
                            maxLength={500}
                            className="field w-full"
                            value={form.data.payment_purpose}
                            onChange={(event) =>
                                form.setData(
                                    'payment_purpose',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Penerima" error={form.errors.recipient}>
                        <input
                            required
                            maxLength={200}
                            className="field w-full"
                            value={form.data.recipient}
                            onChange={(event) =>
                                form.setData('recipient', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Nominal" error={form.errors.amount}>
                        <input
                            required
                            inputMode="decimal"
                            pattern="(?:0|[1-9][0-9]{0,17})(?:\.[0-9]{1,2})?"
                            placeholder="0.00"
                            className="field w-full"
                            value={form.data.amount}
                            onChange={(event) =>
                                form.setData('amount', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Mata uang (kode 3 huruf)"
                        error={form.errors.currency}
                    >
                        <input
                            required
                            minLength={3}
                            maxLength={3}
                            pattern="[A-Z]{3}"
                            placeholder="IDR"
                            className="field w-full uppercase"
                            value={form.data.currency}
                            onChange={(event) =>
                                form.setData(
                                    'currency',
                                    event.target.value.toUpperCase(),
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Tanggal permintaan"
                        error={form.errors.requested_at}
                    >
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.requested_at}
                            onChange={(event) =>
                                form.setData('requested_at', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <Field label="Catatan (opsional)" error={form.errors.notes}>
                    <textarea
                        maxLength={2000}
                        rows={3}
                        className="field w-full"
                        value={form.data.notes}
                        onChange={(event) =>
                            form.setData('notes', event.target.value)
                        }
                    />
                </Field>
                <fieldset className="space-y-2">
                    <legend className="label">
                        Referensi Invoice Vendor (opsional)
                    </legend>
                    {vendorInvoices.map((invoice) => (
                        <label key={invoice.id} className="flex gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.vendor_invoice_ids.includes(
                                    invoice.id,
                                )}
                                onChange={() =>
                                    form.setData(
                                        'vendor_invoice_ids',
                                        form.data.vendor_invoice_ids.includes(
                                            invoice.id,
                                        )
                                            ? form.data.vendor_invoice_ids.filter(
                                                  (id) => id !== invoice.id,
                                              )
                                            : [
                                                  ...form.data
                                                      .vendor_invoice_ids,
                                                  invoice.id,
                                              ],
                                    )
                                }
                            />
                            <span>
                                {invoice.vendor_name} ·{' '}
                                {invoice.vendor_invoice_number} ·{' '}
                                {invoice.invoice_uuid}
                            </span>
                        </label>
                    ))}
                    {vendorInvoices.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada Invoice Vendor draft yang dapat
                            direferensikan.
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        Referensi tidak mengubah nilai, status invoice, atau
                        status Payment Request.
                    </p>
                </fieldset>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Payment Request tidak otomatis terkait Purchase Request,
                    Invoice Vendor, atau rekening. Pencatatan draft tidak
                    mengirim atau membayar dana.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Draft'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

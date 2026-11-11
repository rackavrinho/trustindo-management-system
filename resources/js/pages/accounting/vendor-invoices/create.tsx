import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

export default function VendorInvoiceCreate({ today }: { today: string }) {
    const form = useForm({
        vendor_name: '',
        vendor_invoice_number: '',
        invoice_date: today,
        amount: '',
        currency: '',
        description: '',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/accounting/vendor-invoices', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat Invoice Vendor" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Invoice Vendor"
                    description="Simpan informasi invoice Vendor sebagai draft internal."
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/vendor-invoices">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Nama Vendor" error={form.errors.vendor_name}>
                        <input
                            required
                            maxLength={200}
                            className="field w-full"
                            value={form.data.vendor_name}
                            onChange={(event) =>
                                form.setData('vendor_name', event.target.value)
                            }
                        />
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
                            onChange={(event) =>
                                form.setData(
                                    'vendor_invoice_number',
                                    event.target.value,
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
                            onChange={(event) =>
                                form.setData('invoice_date', event.target.value)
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
                </div>
                <Field
                    label="Deskripsi / catatan (opsional)"
                    error={form.errors.description}
                >
                    <textarea
                        maxLength={4000}
                        rows={4}
                        className="field w-full"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                    />
                </Field>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Draft ini bukan bukti verifikasi, approval, penerbitan, atau
                    pembayaran. Invoice duplikat diperiksa berdasarkan nama
                    Vendor dan nomor invoice yang dinormalisasi.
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

import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Customer = { id: number; name: string; customer_code: string | null };
type Quotation = {
    id: number;
    quotation_uuid: string;
    customer_id: number;
    customer: string;
    status: string;
    currency: string;
    total_amount: string;
};
type QuotationAmountConfirmation = {
    order_amount: string;
    currency: string;
    quotations: { id: number; currency: string; total_amount: string }[];
};
type Props = { customers: Customer[]; quotations: Quotation[]; today: string };

function amountToCents(amount: string): bigint | null {
    const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(amount);
    if (!match) return null;
    return BigInt(match[1]) * 100n + BigInt((match[2] ?? '').padEnd(2, '0'));
}

function formatCents(cents: bigint): string {
    const negative = cents < 0n;
    const absolute = negative ? -cents : cents;
    const whole = absolute / 100n;
    const fraction = (absolute % 100n).toString().padStart(2, '0');
    return `${negative ? '-' : ''}${whole}.${fraction}`;
}
export default function CustomerPoCreate({
    customers,
    quotations,
    today,
}: Props) {
    const form = useForm({
        customer_id: '',
        external_po_number: '',
        po_date: today,
        received_at: `${today}T09:00`,
        currency: 'IDR',
        order_amount: '',
        quotation_ids: [] as number[],
        quotation_amount_confirmation:
            null as QuotationAmountConfirmation | null,
    });
    const customerQuotations = quotations.filter(
        (quotation) => String(quotation.customer_id) === form.data.customer_id,
    );
    const toggleQuotation = (id: number, checked: boolean) =>
        form.setData(
            'quotation_ids',
            checked
                ? [...form.data.quotation_ids, id]
                : form.data.quotation_ids.filter((item) => item !== id),
        );
    const comparableQuotations = customerQuotations
        .filter(
            (quotation) =>
                form.data.quotation_ids.includes(quotation.id) &&
                quotation.currency === form.data.currency,
        )
        .sort((left, right) => left.id - right.id);
    const orderAmountCents = amountToCents(form.data.order_amount);
    const differentQuotations = comparableQuotations.filter((quotation) => {
        const quotationAmountCents = amountToCents(quotation.total_amount);
        return (
            orderAmountCents !== null &&
            quotationAmountCents !== null &&
            orderAmountCents !== quotationAmountCents
        );
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        const confirmation: QuotationAmountConfirmation | null =
            differentQuotations.length > 0
                ? {
                      order_amount: form.data.order_amount,
                      currency: form.data.currency,
                      quotations: comparableQuotations.map((quotation) => ({
                          id: quotation.id,
                          currency: quotation.currency,
                          total_amount: quotation.total_amount,
                      })),
                  }
                : null;

        if (confirmation) {
            const details = differentQuotations
                .map((quotation) => {
                    const quoteCents = amountToCents(quotation.total_amount);
                    const poCents = orderAmountCents;
                    const difference =
                        quoteCents !== null && poCents !== null
                            ? formatCents(poCents - quoteCents)
                            : '—';
                    return `${quotation.quotation_uuid}: Quotation ${quotation.currency} ${quotation.total_amount}; PO ${form.data.currency} ${form.data.order_amount}; selisih ${form.data.currency} ${difference}`;
                })
                .join('\n');

            if (
                !window.confirm(
                    `Nominal PO berbeda dari Quotation berikut. Periksa nominal dan selisihnya sebelum melanjutkan:\n\n${details}\n\nLanjutkan menyimpan Customer PO dengan nominal yang dicatat?`,
                )
            ) {
                return;
            }
        }

        form.transform((data) => ({
            ...data,
            quotation_amount_confirmation: confirmation,
        }));
        form.post('/sales/customer-pos', {
            preserveScroll: true,
            onFinish: () => form.transform((data) => data),
        });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat PO Customer" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat PO Customer"
                    description="Catat dokumen PO yang diterima. Hanya Quotation released yang dapat dipilih sebagai referensi."
                />
                <Button asChild variant="outline">
                    <Link href="/sales/customer-pos">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Customer" error={form.errors.customer_id}>
                        <select
                            required
                            className="field w-full"
                            value={form.data.customer_id}
                            onChange={(event) =>
                                form.setData({
                                    ...form.data,
                                    customer_id: event.target.value,
                                    quotation_ids: [],
                                })
                            }
                        >
                            <option value="">Pilih Customer</option>
                            {customers.map((customer) => (
                                <option key={customer.id} value={customer.id}>
                                    {customer.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label="Nomor PO eksternal"
                        error={form.errors.external_po_number}
                    >
                        <input
                            required
                            maxLength={120}
                            className="field w-full"
                            value={form.data.external_po_number}
                            onChange={(event) =>
                                form.setData(
                                    'external_po_number',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Tanggal PO" error={form.errors.po_date}>
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.po_date}
                            onChange={(event) =>
                                form.setData('po_date', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Tanggal diterima"
                        error={form.errors.received_at}
                    >
                        <input
                            required
                            type="datetime-local"
                            className="field w-full"
                            value={form.data.received_at}
                            onChange={(event) =>
                                form.setData('received_at', event.target.value)
                            }
                        />
                    </Field>
                    <Field label="Mata uang" error={form.errors.currency}>
                        <input
                            required
                            maxLength={3}
                            minLength={3}
                            pattern="[A-Z]{3}"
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
                    <Field label="Nominal PO" error={form.errors.order_amount}>
                        <input
                            required
                            min="0"
                            step="0.01"
                            type="number"
                            className="field w-full"
                            value={form.data.order_amount}
                            onChange={(event) =>
                                form.setData('order_amount', event.target.value)
                            }
                        />
                    </Field>
                </div>
                <fieldset className="space-y-2">
                    <legend className="label">
                        Referensi Quotation (opsional)
                    </legend>
                    {!form.data.customer_id ? (
                        <p className="text-sm text-muted-foreground">
                            Pilih Customer untuk melihat quotation yang dapat
                            Anda akses.
                        </p>
                    ) : customerQuotations.length ? (
                        customerQuotations.map((quotation) => (
                            <label
                                key={quotation.id}
                                className="flex items-start gap-3 rounded-lg border border-divider p-3 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    checked={form.data.quotation_ids.includes(
                                        quotation.id,
                                    )}
                                    onChange={(event) =>
                                        toggleQuotation(
                                            quotation.id,
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    <span className="font-medium">
                                        {quotation.quotation_uuid}
                                    </span>
                                    <span className="block text-muted-foreground">
                                        {quotation.customer} ·{' '}
                                        {quotation.status} ·{' '}
                                        {quotation.currency}{' '}
                                        {quotation.total_amount}
                                    </span>
                                </span>
                            </label>
                        ))
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada Quotation released untuk Customer ini
                            dalam scope Anda.
                        </p>
                    )}
                </fieldset>
                {form.errors['quotation_ids.0'] && (
                    <p className="text-sm text-destructive" role="alert">
                        {form.errors['quotation_ids.0']}
                    </p>
                )}
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Status hasil pencatatan adalah recorded. PO tidak otomatis
                    diverifikasi atau disetujui.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>Simpan PO</Button>
                </div>
            </form>
        </div>
    );
}

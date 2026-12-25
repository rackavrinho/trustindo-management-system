import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type VendorInvoiceOption = {
    id: number;
    invoice_uuid: string;
    vendor_name: string;
    supplier_id: number | null;
    vendor_invoice_number: string;
    amount: string;
    currency: string;
    status: string;
};
type PurchaseRequestOption = {
    id: number;
    request_uuid: string;
    created_at: string | null;
    department: string;
    status: string;
    total_estimated: string;
};
type Department = { id: number; name: string; code: string };

function toMinorUnits(value: string): bigint {
    const [whole, fraction = ''] = value.split('.');
    return BigInt(whole || '0') * 100n + BigInt((fraction + '00').slice(0, 2));
}

function fromMinorUnits(value: bigint): string {
    const whole = value / 100n;
    const fraction = (value % 100n).toString().padStart(2, '0');
    return `${whole}.${fraction}`;
}

function formatAmount(value: string): string {
    const [whole, fraction = '00'] = value.split('.');
    return `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${fraction.padEnd(2, '0')}`;
}

function invoicesHaveSameVendor(
    first: VendorInvoiceOption,
    second: VendorInvoiceOption,
): boolean {
    return (
        first.vendor_name.trim().replace(/\s+/g, ' ').toUpperCase() ===
            second.vendor_name.trim().replace(/\s+/g, ' ').toUpperCase() &&
        (first.supplier_id === null ||
            second.supplier_id === null ||
            first.supplier_id === second.supplier_id)
    );
}

export default function PaymentRequestCreate({
    today,
    vendorInvoices = [],
    purchaseRequests = [],
    departmentAssignmentRequired,
    departments,
}: {
    today: string;
    vendorInvoices?: VendorInvoiceOption[];
    purchaseRequests?: PurchaseRequestOption[];
    departmentAssignmentRequired: boolean;
    departments: Department[];
}) {
    const form = useForm({
        department_id: '',
        payment_purpose: '',
        recipient: '',
        amount: '',
        currency: '',
        requested_at: today,
        notes: '',
        vendor_invoice_ids: [] as number[],
        purchase_request_ids: [] as number[],
    });
    const selectedInvoices = vendorInvoices.filter((invoice) =>
        form.data.vendor_invoice_ids.includes(invoice.id),
    );
    const selectedInvoiceTotal = selectedInvoices.reduce(
        (total, invoice) => total + toMinorUnits(invoice.amount),
        0n,
    );

    const toggleVendorInvoice = (invoice: VendorInvoiceOption) => {
        const currentIds = form.data.vendor_invoice_ids;
        const isSelected = currentIds.includes(invoice.id);
        const nextInvoices = isSelected
            ? selectedInvoices.filter((selected) => selected.id !== invoice.id)
            : [...selectedInvoices, invoice];

        if (!isSelected && selectedInvoices.length > 0) {
            if (
                !invoicesHaveSameVendor(selectedInvoices[0], invoice) ||
                invoice.currency !== selectedInvoices[0].currency
            ) {
                return;
            }
        }

        const nextIds = isSelected
            ? currentIds.filter((id) => id !== invoice.id)
            : [...currentIds, invoice.id];
        form.setData('vendor_invoice_ids', nextIds);

        if (nextInvoices.length > 0) {
            const total = nextInvoices.reduce(
                (sum, selected) => sum + toMinorUnits(selected.amount),
                0n,
            );
            form.setData('amount', fromMinorUnits(total));
            form.setData('currency', nextInvoices[0].currency);
            form.setData('recipient', nextInvoices[0].vendor_name);
        }
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            if (departmentAssignmentRequired) return data;
            const { department_id: _departmentId, ...payload } = data;
            return payload;
        });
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
                {departmentAssignmentRequired && (
                    <Field
                        label="Department Accounting *"
                        error={form.errors.department_id}
                    >
                        <select
                            required
                            className="field w-full"
                            value={form.data.department_id}
                            onChange={(event) =>
                                form.setData(
                                    'department_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">
                                Pilih Department Accounting
                            </option>
                            {departments.map((department) => (
                                <option
                                    key={department.id}
                                    value={department.id}
                                >
                                    {department.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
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
                            readOnly={selectedInvoices.length > 0}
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
                            readOnly={selectedInvoices.length > 0}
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
                            readOnly={selectedInvoices.length > 0}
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
                        Referensi Purchase Request (opsional)
                    </legend>
                    {purchaseRequests.map((purchaseRequest) => (
                        <label
                            key={purchaseRequest.id}
                            className="flex items-start gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                checked={form.data.purchase_request_ids.includes(
                                    purchaseRequest.id,
                                )}
                                onChange={() =>
                                    form.setData(
                                        'purchase_request_ids',
                                        form.data.purchase_request_ids.includes(
                                            purchaseRequest.id,
                                        )
                                            ? form.data.purchase_request_ids.filter(
                                                  (id) =>
                                                      id !== purchaseRequest.id,
                                              )
                                            : [
                                                  ...form.data
                                                      .purchase_request_ids,
                                                  purchaseRequest.id,
                                              ],
                                    )
                                }
                            />
                            <span>
                                {purchaseRequest.request_uuid} ·{' '}
                                {purchaseRequest.created_at || '—'} ·{' '}
                                {purchaseRequest.department} ·{' '}
                                {purchaseRequest.status} · estimasi{' '}
                                {purchaseRequest.total_estimated}
                            </span>
                        </label>
                    ))}
                    {purchaseRequests.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada Purchase Request draft yang dapat
                            direferensikan dalam scope akses Anda.
                        </p>
                    )}
                    {form.errors.purchase_request_ids && (
                        <p className="text-sm text-destructive">
                            {form.errors.purchase_request_ids}
                        </p>
                    )}
                </fieldset>
                <fieldset className="space-y-2">
                    <legend className="label">
                        Referensi Invoice Vendor (opsional)
                    </legend>
                    {vendorInvoices.map((invoice) => (
                        <label key={invoice.id} className="flex gap-2 text-sm">
                            <input
                                type="checkbox"
                                disabled={
                                    selectedInvoices.length > 0 &&
                                    !form.data.vendor_invoice_ids.includes(
                                        invoice.id,
                                    ) &&
                                    (!invoicesHaveSameVendor(
                                        selectedInvoices[0],
                                        invoice,
                                    ) ||
                                        invoice.currency !==
                                            selectedInvoices[0].currency)
                                }
                                checked={form.data.vendor_invoice_ids.includes(
                                    invoice.id,
                                )}
                                onChange={() => toggleVendorInvoice(invoice)}
                            />
                            <span>
                                {invoice.vendor_name} ·{' '}
                                {invoice.vendor_invoice_number} ·{' '}
                                {invoice.invoice_uuid} · {invoice.currency}{' '}
                                {formatAmount(invoice.amount)}
                            </span>
                        </label>
                    ))}
                    {vendorInvoices.length === 0 && (
                        <p className="text-sm text-muted-foreground">
                            Tidak ada Invoice Vendor draft yang dapat
                            direferensikan dan belum pernah digunakan.
                        </p>
                    )}
                    {form.errors.vendor_invoice_ids && (
                        <p className="text-sm text-destructive">
                            {form.errors.vendor_invoice_ids}
                        </p>
                    )}
                    {form.errors.currency && (
                        <p className="text-sm text-destructive">
                            {form.errors.currency}
                        </p>
                    )}
                    {selectedInvoices.length > 0 && (
                        <p className="text-sm font-medium">
                            Total invoice dipilih:{' '}
                            {selectedInvoices[0].currency}{' '}
                            {formatAmount(fromMinorUnits(selectedInvoiceTotal))}
                        </p>
                    )}
                    <p className="text-xs text-muted-foreground">
                        Referensi menggunakan skema pengajuan penuh: nominal
                        Payment Request harus sama dengan total invoice yang
                        dipilih. Pembayaran sebagian atau cicilan tidak
                        didukung. Hanya invoice dari vendor serta mata uang yang
                        sama dapat dipilih bersama, dan invoice yang sudah
                        digunakan tidak dapat dipilih kembali.
                    </p>
                </fieldset>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Referensi dokumen bersifat administratif. Referensi tidak
                    menyetujui Purchase Request, mengalokasikan nominal,
                    mengubah status dokumen, atau mengirim/membayar dana.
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

import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

type Account = {
    id: number;
    bank_name: string;
    account_number_masked: string;
    currency: string;
};
export default function ReconciliationCreate({
    accounts,
    today,
}: {
    accounts: Account[];
    today: string;
}) {
    const form = useForm({
        company_bank_account_id: '',
        transaction_date: today,
        direction: 'outflow',
        amount: '',
        transaction_reference: '',
        source_description: '',
    });
    const account = accounts.find(
        (item) => String(item.id) === form.data.company_bank_account_id,
    );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/accounting/reconciliation', { preserveScroll: true });
    };
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Catat Referensi Mutasi" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Catat Referensi Mutasi"
                    description="Catatan manual untuk persiapan. Data ini belum diverifikasi bank dan belum dicocokkan."
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/reconciliation">Daftar</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Rekening perusahaan"
                        error={form.errors.company_bank_account_id}
                    >
                        <select
                            required
                            className="field w-full"
                            value={form.data.company_bank_account_id}
                            onChange={(event) =>
                                form.setData(
                                    'company_bank_account_id',
                                    event.target.value,
                                )
                            }
                        >
                            <option value="">Pilih rekening</option>
                            {accounts.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.bank_name} ·{' '}
                                    {item.account_number_masked} ·{' '}
                                    {item.currency}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field
                        label="Tanggal transaksi"
                        error={form.errors.transaction_date}
                    >
                        <input
                            required
                            type="date"
                            className="field w-full"
                            value={form.data.transaction_date}
                            onChange={(event) =>
                                form.setData(
                                    'transaction_date',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field label="Jenis mutasi" error={form.errors.direction}>
                        <select
                            className="field w-full"
                            value={form.data.direction}
                            onChange={(event) =>
                                form.setData('direction', event.target.value)
                            }
                        >
                            <option value="inflow">Uang masuk</option>
                            <option value="outflow">Uang keluar</option>
                        </select>
                    </Field>
                    <Field
                        label={`Nominal${account ? ` (${account.currency})` : ''}`}
                        error={form.errors.amount}
                    >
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
                        label="Referensi transaksi (opsional)"
                        error={form.errors.transaction_reference}
                    >
                        <input
                            maxLength={150}
                            className="field w-full"
                            value={form.data.transaction_reference}
                            onChange={(event) =>
                                form.setData(
                                    'transaction_reference',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                </div>
                <Field
                    label="Keterangan sumber"
                    error={form.errors.source_description}
                >
                    <textarea
                        required
                        maxLength={4000}
                        rows={4}
                        className="field w-full"
                        value={form.data.source_description}
                        onChange={(event) =>
                            form.setData(
                                'source_description',
                                event.target.value,
                            )
                        }
                    />
                </Field>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Mata uang mengikuti rekening yang dipilih. Pencatatan ini
                    tidak membuat saldo, pembayaran, jurnal, atau pencocokan.
                    Status akan tetap belum diverifikasi dan belum dicocokkan.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing || accounts.length === 0}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Referensi'}
                    </Button>
                </div>
            </form>
            {!accounts.length && (
                <p className="text-sm text-muted-foreground">
                    Tidak ada rekening yang dapat dipilih. Pastikan Anda
                    memiliki izin melihat Rekening dan ada rekening yang
                    tersedia.
                </p>
            )}
        </div>
    );
}

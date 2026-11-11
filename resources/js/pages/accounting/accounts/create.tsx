import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';

export default function CompanyBankAccountCreate() {
    const form = useForm({
        bank_name: '',
        account_holder: '',
        account_number: '',
        currency: '',
        status: 'active',
    });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/accounting/accounts', { preserveScroll: true });
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Tambah Rekening" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Tambah Rekening Perusahaan"
                    description="Nomor rekening akan dienkripsi saat disimpan dan tidak dapat dilihat kembali secara utuh."
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/accounts">Daftar Rekening</Link>
                </Button>
            </div>
            <form onSubmit={submit} className="panel max-w-3xl space-y-5 p-5">
                <Errors errors={form.errors} />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Nama bank" error={form.errors.bank_name}>
                        <input
                            required
                            maxLength={120}
                            autoComplete="organization"
                            className="field w-full"
                            value={form.data.bank_name}
                            onChange={(event) =>
                                form.setData('bank_name', event.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Nama pemilik rekening"
                        error={form.errors.account_holder}
                    >
                        <input
                            required
                            maxLength={160}
                            autoComplete="name"
                            className="field w-full"
                            value={form.data.account_holder}
                            onChange={(event) =>
                                form.setData(
                                    'account_holder',
                                    event.target.value,
                                )
                            }
                        />
                    </Field>
                    <Field
                        label="Nomor rekening"
                        error={form.errors.account_number}
                    >
                        <input
                            required
                            minLength={4}
                            maxLength={50}
                            autoComplete="off"
                            inputMode="text"
                            pattern="[A-Za-z0-9](?:[A-Za-z0-9 .]|-){2,48}[A-Za-z0-9]"
                            className="field w-full font-mono"
                            value={form.data.account_number}
                            onChange={(event) =>
                                form.setData(
                                    'account_number',
                                    event.target.value,
                                )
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
                    <Field label="Status" error={form.errors.status}>
                        <select
                            className="field w-full"
                            value={form.data.status}
                            onChange={(event) =>
                                form.setData('status', event.target.value)
                            }
                        >
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>
                    </Field>
                </div>
                <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                    Nomor rekening tidak akan tampil penuh di daftar, detail,
                    atau audit. Rekening ini belum terhubung ke Payment Request
                    dan tidak memiliki saldo/transaksi.
                </p>
                <div className="flex justify-end">
                    <Button disabled={form.processing}>
                        {form.processing ? 'Menyimpan…' : 'Simpan Rekening'}
                    </Button>
                </div>
            </form>
        </div>
    );
}

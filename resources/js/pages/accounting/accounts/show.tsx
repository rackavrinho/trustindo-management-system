import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Account = {
    id: number;
    account_uuid: string;
    bank_name: string;
    account_holder: string;
    account_number_masked: string;
    currency: string;
    status: string;
    created_by: string | null;
    created_department: string | null;
    created_department_code: string | null;
    created_at: string;
};

export default function CompanyBankAccountShow({
    account,
}: {
    account: Account;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Rekening" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Rekening Perusahaan"
                    description={account.account_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/accounts">Daftar Rekening</Link>
                </Button>
            </div>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <p className="text-xs text-muted-foreground">Nama bank</p>
                    <p className="mt-1 font-semibold">{account.bank_name}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Pemilik rekening
                    </p>
                    <p className="mt-1">{account.account_holder}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Nomor rekening
                    </p>
                    <p className="mt-1 font-mono">
                        {account.account_number_masked}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Nomor lengkap tidak ditampilkan.
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Mata uang</p>
                    <p className="mt-1">{account.currency}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Status</p>
                    <p className="mt-1">
                        {account.status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Dicatat oleh
                    </p>
                    <p className="mt-1">
                        {account.created_by ?? '—'} ·{' '}
                        {account.created_department ?? 'Super Admin'}
                        {account.created_department_code
                            ? ` (${account.created_department_code})`
                            : ''}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {formatDate(account.created_at)}
                    </p>
                </div>
            </section>
            <p className="text-sm text-muted-foreground">
                Master data ini tidak mencatat saldo, transaksi, transfer, atau
                rekonsiliasi.
            </p>
        </div>
    );
}

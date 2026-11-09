import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type Account = { id: number; account_uuid: string; bank_name: string; account_holder: string; account_number_masked: string; currency: string; status: string; created_by: string | null };
type Props = { accounts: Paginated<Account>; filters: { search: string }; canCreate: boolean };

export default function AccountsIndex({ accounts, filters, canCreate }: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => { event.preventDefault(); router.get('/accounting/accounts', { search: search || undefined }, { preserveState: true, preserveScroll: true, replace: true }); };

    return <div className="min-w-0 space-y-6"><Head title="Rekening" /><div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"><PageTitle title="Rekening Perusahaan" description="Master rekening bank perusahaan. Nomor rekening hanya ditampilkan dalam bentuk masked; fitur ini tidak mencatat saldo atau transaksi." />{canCreate && <Button asChild><Link href="/accounting/accounts/create">Tambah Rekening</Link></Button>}</div>
        <section className="panel p-4 sm:p-5"><form role="search" onSubmit={submit} className="mb-5 flex flex-col gap-2 sm:flex-row"><input className="field min-w-0 flex-1" aria-label="Cari rekening" placeholder="Cari bank, pemilik, currency, atau UUID..." value={search} onChange={(event) => setSearch(event.target.value)} /><Button variant="outline"><Search className="mr-2 size-4" />Cari</Button></form>
            {accounts.data.length ? <div className="overflow-x-auto rounded-sm" role="region" aria-label="Daftar rekening perusahaan" tabIndex={0}><table className="w-full min-w-[800px] text-left text-sm"><thead><tr className="text-muted-foreground"><th className="p-3">Bank</th><th className="p-3">Pemilik Rekening</th><th className="p-3">Nomor</th><th className="p-3">Currency</th><th className="p-3">Status</th><th className="p-3">Pembuat</th></tr></thead><tbody>{accounts.data.map((account) => <tr key={account.id} className="border-t border-divider"><td className="p-3"><Link className="font-semibold text-primary hover:underline" href={`/accounting/accounts/${account.id}`}>{account.bank_name}</Link></td><td className="p-3">{account.account_holder}</td><td className="p-3 font-mono">{account.account_number_masked}</td><td className="p-3">{account.currency}</td><td className="p-3"><span className="inline-flex rounded-full border border-divider px-2.5 py-1 text-xs">{account.status === 'active' ? 'Aktif' : 'Nonaktif'}</span></td><td className="p-3">{account.created_by ?? '—'}</td></tr>)}</tbody></table></div> : <RecordEmpty title={filters.search ? 'Tidak ditemukan' : 'Belum ada rekening'} description={filters.search ? 'Tidak ada rekening yang cocok dengan pencarian.' : 'Rekening yang dapat diakses oleh departemen Accounting akan muncul di sini.'} createHref={canCreate ? '/accounting/accounts/create' : undefined} createLabel="Tambah Rekening" />}
            <Pagination page={accounts} />
        </section>
    </div>;
}

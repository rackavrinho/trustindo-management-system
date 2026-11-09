import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';

type PurchaseRequest = { id: number; request_uuid: string; requester: string; department: string; department_code: string; description: string; item_count: number; total_estimated: string; status: string; created_at: string };
type Props = { purchaseRequests: Paginated<PurchaseRequest>; filters: { search: string }; canCreate: boolean };
function formatEstimate(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function PurchaseRequestsIndex({ purchaseRequests, filters, canCreate }: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get('/accounting/purchase-requests', { search: search || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    };

    return <div className="min-w-0 space-y-6">
        <Head title="Purchase Request" />
        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"><PageTitle title="Purchase Request" description="Draft kebutuhan pengadaan milik Anda. Estimasi dihitung server; mata uang belum ditetapkan." />{canCreate && <Button asChild><Link href="/accounting/purchase-requests/create">Buat Purchase Request</Link></Button>}</div>
        <section className="panel p-4 sm:p-5">
            <form role="search" onSubmit={submit} className="mb-5 flex flex-col gap-2 sm:flex-row"><input className="field min-w-0 flex-1" aria-label="Cari Purchase Request" placeholder="Cari UUID, uraian, item, atau departemen..." value={search} onChange={(event) => setSearch(event.target.value)} /><Button variant="outline"><Search className="mr-2 size-4" />Cari</Button></form>
            {purchaseRequests.data.length ? <div className="overflow-x-auto rounded-sm" role="region" aria-label="Daftar Purchase Request" tabIndex={0}><table className="w-full min-w-[900px] text-left text-sm"><thead><tr className="text-muted-foreground"><th className="p-3">Permintaan</th><th className="p-3">Pemohon</th><th className="p-3">Departemen</th><th className="p-3">Kebutuhan</th><th className="p-3">Item</th><th className="p-3">Total estimasi</th><th className="p-3">Status</th></tr></thead><tbody>{purchaseRequests.data.map((row) => <tr key={row.id} className="border-t border-divider"><td className="p-3"><Link className="font-semibold text-primary hover:underline" href={`/accounting/purchase-requests/${row.id}`}>{row.request_uuid.slice(0, 12)}…</Link></td><td className="p-3">{row.requester}</td><td className="p-3">{row.department}</td><td className="max-w-sm truncate p-3">{row.description}</td><td className="p-3">{row.item_count}</td><td className="p-3 font-semibold">{formatEstimate(row.total_estimated)}</td><td className="p-3"><StatusBadge status={row.status} /></td></tr>)}</tbody></table></div> : <RecordEmpty title={filters.search ? 'Tidak ditemukan' : 'Belum ada Purchase Request'} description={filters.search ? 'Tidak ada draft milik Anda yang cocok dengan pencarian.' : 'Draft Purchase Request yang Anda buat akan muncul di sini.'} createHref={canCreate ? '/accounting/purchase-requests/create' : undefined} createLabel="Buat Purchase Request" />}
            <Pagination page={purchaseRequests} />
        </section>
    </div>;
}

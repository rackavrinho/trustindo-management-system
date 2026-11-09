import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { RecordEmpty, StatusBadge } from '@/components/sales-records';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination, type Paginated } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type VendorInvoice = { id: number; invoice_uuid: string; vendor_name: string; vendor_invoice_number: string; invoice_date: string; amount: string; currency: string; requester: string; department: string; status: string };
type Props = { vendorInvoices: Paginated<VendorInvoice>; filters: { search: string }; canCreate: boolean };
function amount(value: string): string { const [integer, fraction] = value.split('.'); return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`; }

export default function VendorInvoicesIndex({ vendorInvoices, filters, canCreate }: Props) {
    const [search, setSearch] = useState(filters.search);
    const submit = (event: FormEvent) => { event.preventDefault(); router.get('/accounting/vendor-invoices', { search: search || undefined }, { preserveState: true, preserveScroll: true, replace: true }); };
    return <div className="min-w-0 space-y-6"><Head title="Invoice Vendor" /><div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start"><PageTitle title="Invoice Vendor" description="Pencatatan draft invoice yang diterima dari Vendor. Draft ini belum diverifikasi, disetujui, atau dibayar." />{canCreate && <Button asChild><Link href="/accounting/vendor-invoices/create">Catat Invoice Vendor</Link></Button>}</div>
        <section className="panel p-4 sm:p-5"><form role="search" onSubmit={submit} className="mb-5 flex flex-col gap-2 sm:flex-row"><input className="field min-w-0 flex-1" aria-label="Cari Invoice Vendor" placeholder="Cari Vendor, nomor invoice, atau UUID..." value={search} onChange={(event) => setSearch(event.target.value)} /><Button variant="outline"><Search className="mr-2 size-4" />Cari</Button></form>
            {vendorInvoices.data.length ? <div className="overflow-x-auto rounded-sm" role="region" aria-label="Daftar Invoice Vendor" tabIndex={0}><table className="w-full min-w-[900px] text-left text-sm"><thead><tr className="text-muted-foreground"><th className="p-3">Vendor</th><th className="p-3">Nomor Invoice</th><th className="p-3">Tanggal</th><th className="p-3">Nominal</th><th className="p-3">Departemen</th><th className="p-3">Status</th></tr></thead><tbody>{vendorInvoices.data.map((row) => <tr key={row.id} className="border-t border-divider"><td className="p-3"><Link className="font-semibold text-primary hover:underline" href={`/accounting/vendor-invoices/${row.id}`}>{row.vendor_name}</Link></td><td className="p-3">{row.vendor_invoice_number}</td><td className="p-3">{formatDate(row.invoice_date)}</td><td className="p-3 font-semibold">{row.currency} {amount(row.amount)}</td><td className="p-3">{row.department}</td><td className="p-3"><StatusBadge status={row.status} /></td></tr>)}</tbody></table></div> : <RecordEmpty title={filters.search ? 'Tidak ditemukan' : 'Belum ada Invoice Vendor'} description={filters.search ? 'Tidak ada draft milik Anda yang cocok dengan pencarian.' : 'Draft Invoice Vendor yang Anda catat akan muncul di sini.'} createHref={canCreate ? '/accounting/vendor-invoices/create' : undefined} createLabel="Catat Invoice Vendor" />}
            <Pagination page={vendorInvoices} />
        </section>
    </div>;
}

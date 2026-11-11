import { Head, Link } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/sales-format';

type Supplier = {
    id: number;
    name: string;
    contact_person: string | null;
    email: string | null;
    phone: string | null;
    address: string | null;
    creator: string | null;
    created_at: string;
};
export default function SupplierShow({ supplier }: { supplier: Supplier }) {
    const rows = [
        ['Nama Supplier/Vendor', supplier.name],
        ['Nama kontak', supplier.contact_person],
        ['Email', supplier.email],
        ['Telepon', supplier.phone],
        ['Alamat', supplier.address],
        ['Dibuat oleh', supplier.creator],
        ['Tanggal dibuat', formatDate(supplier.created_at)],
    ] as const;
    return (
        <div className="space-y-6">
            <Head title={`${supplier.name} · Supplier & Vendor`} />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={supplier.name}
                    description="Detail master Supplier & Vendor."
                />
                <Button asChild variant="outline">
                    <Link href="/purchasing/suppliers">Kembali</Link>
                </Button>
            </div>
            <section className="panel divide-y divide-divider">
                {rows.map(([label, value]) => (
                    <div
                        key={label}
                        className="grid gap-1 p-4 sm:grid-cols-[220px_1fr] sm:gap-4"
                    >
                        <dt className="text-sm text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value || '—'}</dd>
                    </div>
                ))}
            </section>
        </div>
    );
}

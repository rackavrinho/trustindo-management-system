import { Head, Link } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/sales-format';

type FleetUnit = {
    id: number;
    unit_code: string;
    license_plate: string;
    unit_name: string | null;
    creator: string | null;
    created_at: string;
};

export default function FleetUnitShow({ unit }: { unit: FleetUnit }) {
    const rows = [
        ['Kode Unit', unit.unit_code],
        ['Nomor Polisi', unit.license_plate],
        ['Nama Unit', unit.unit_name],
        ['Dicatat oleh', unit.creator],
        ['Tanggal dibuat', formatDate(unit.created_at)],
    ] as const;

    return (
        <div className="space-y-6">
            <Head title={`${unit.unit_code} · Unit Armada`} />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title={unit.unit_code}
                    description="Detail Unit Armada — functional draft."
                />
                <Button asChild variant="outline">
                    <Link href="/operational/fleet-units">Kembali</Link>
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

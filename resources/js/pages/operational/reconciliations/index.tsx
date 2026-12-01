import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

type Row = {
    id: number;
    reconciliation_uuid: string;
    customer: string | null;
    delivery_note_count: number;
    created_at: string;
};
export default function OperationalReconciliationIndex({
    reconciliations,
    canCreate,
}: {
    reconciliations: { data: Row[] };
    canCreate: boolean;
}) {
    return (
        <div className="space-y-6">
            <Head title="Rekonsil Operasional" />
            <div className="flex justify-between">
                <PageTitle
                    title="Rekonsil Operasional"
                    description="Pencatatan referensi Surat Jalan Customer dari jalur Operational."
                />
                {canCreate && (
                    <Button asChild>
                        <Link href="/operational/reconciliations/create">
                            Catat Rekonsil
                        </Link>
                    </Button>
                )}
            </div>
            <section className="panel divide-y divide-divider">
                {reconciliations.data.map((row) => (
                    <Link
                        className="flex justify-between p-4 hover:bg-muted/30"
                        key={row.id}
                        href={`/operational/reconciliations/${row.id}`}
                    >
                        <span>
                            <strong>{row.reconciliation_uuid}</strong>
                            <span className="block text-sm text-muted-foreground">
                                {row.customer ?? '—'}
                            </span>
                        </span>
                        <span>{row.delivery_note_count} Surat Jalan</span>
                    </Link>
                ))}
                {!reconciliations.data.length && (
                    <p className="p-5 text-muted-foreground">
                        Belum ada rekonsil.
                    </p>
                )}
            </section>
        </div>
    );
}

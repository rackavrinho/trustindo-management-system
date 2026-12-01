import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

type Reconciliation = {
    id: number;
    reconciliation_uuid: string;
    customer: string | null;
    delivery_notes: {
        delivery_uuid: string;
        delivery_date: string;
        schedule_reference: string | null;
        quotation_uuid: string | null;
    }[];
};
export default function OperationalReconciliationShow({
    reconciliation,
    canPrintPreview,
}: {
    reconciliation: Reconciliation;
    canPrintPreview: boolean;
}) {
    return (
        <div className="space-y-6">
            <Head title="Detail Rekonsil Operational" />
            <div className="flex justify-between">
                <PageTitle
                    title="Detail Rekonsil Operational"
                    description={reconciliation.reconciliation_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/operational/reconciliations">Daftar</Link>
                </Button>
                {canPrintPreview && (
                    <Button asChild variant="outline">
                        <Link
                            href={`/operational/reconciliations/${reconciliation.id}/print-preview`}
                        >
                            Print Preview
                        </Link>
                    </Button>
                )}
            </div>
            <section className="panel p-5">
                <p className="text-sm text-muted-foreground">Customer</p>
                <p className="font-semibold">
                    {reconciliation.customer ?? '—'}
                </p>
            </section>
            <section className="panel divide-y divide-divider">
                {reconciliation.delivery_notes.map((note) => (
                    <div className="p-4" key={note.delivery_uuid}>
                        <strong>{note.delivery_uuid}</strong>
                        <p className="text-sm text-muted-foreground">
                            Tanggal perjalanan: {note.delivery_date} · Schedule:{' '}
                            {note.schedule_reference ?? '—'} · Quotation:{' '}
                            {note.quotation_uuid ?? '—'}
                        </p>
                    </div>
                ))}
            </section>
            <p className="text-sm text-muted-foreground">
                Referensi ini tidak menyatakan dokumen disetujui atau tagihan
                telah diverifikasi.
            </p>
        </div>
    );
}

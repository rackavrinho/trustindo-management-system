import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel, StatusBadge } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';
type ServiceCompletionData = {
    id: number;
    completion_uuid: string;
    external_po_number: string;
    customer: string;
    completion_date: string;
    service_description: string;
    work_location: string | null;
    recipient_name: string | null;
    notes: string | null;
    status: string;
    customer_snapshot: Record<string, unknown>;
    po_snapshot: Record<string, unknown>;
    service_snapshot: Record<string, unknown>;
};
export default function ServiceCompletionShow({
    serviceCompletion: item,
}: {
    serviceCompletion: ServiceCompletionData;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Penyelesaian Jasa" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Penyelesaian Jasa"
                    description={item.completion_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/service-completions">
                        Daftar Catatan
                    </Link>
                </Button>
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">
                        PO / Customer
                    </p>
                    <p className="mt-1 font-semibold">
                        {item.external_po_number}
                    </p>
                    <p>{item.customer}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal pekerjaan
                    </p>
                    <p className="mt-1">{formatDate(item.completion_date)}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Lokasi</p>
                    <p className="mt-1">{item.work_location ?? '—'}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Penerima tercatat
                    </p>
                    <p className="mt-1">{item.recipient_name ?? '—'}</p>
                </div>
            </section>
            <section className="panel p-5">
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="font-semibold">Uraian pekerjaan</h2>
                    <StatusBadge status={item.status} />
                </div>
                <p className="text-sm whitespace-pre-wrap">
                    {item.service_description}
                </p>
                {item.notes && (
                    <p className="mt-4 text-sm text-muted-foreground">
                        Catatan: {item.notes}
                    </p>
                )}
                <p className="mt-3 text-xs text-muted-foreground">
                    Catatan recorded bukan bukti persetujuan atau penerimaan
                    Customer.
                </p>
            </section>
            <SnapshotPanel
                title="Snapshot pekerjaan"
                data={item.service_snapshot}
            />
            <SnapshotPanel title="Snapshot PO" data={item.po_snapshot} />
        </div>
    );
}

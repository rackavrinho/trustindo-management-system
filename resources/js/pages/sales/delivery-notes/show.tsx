import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel, StatusBadge } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';
type Item = {
    id: number;
    description: string;
    quantity: string;
    unit: string;
    item_snapshot: Record<string, unknown>;
};
type Note = {
    id: number;
    delivery_uuid: string;
    external_po_number: string;
    customer: string;
    delivery_date: string;
    destination_address: string;
    origin_address: string;
    vehicle_details: string | null;
    driver_name: string | null;
    recipient_name: string | null;
    notes: string | null;
    status: string;
    customer_snapshot: Record<string, unknown>;
    po_snapshot: Record<string, unknown>;
    delivery_snapshot: Record<string, unknown>;
    items: Item[];
};
export default function DeliveryNoteShow({
    deliveryNote: note,
    canPrintPreview,
}: {
    deliveryNote: Note;
    canPrintPreview: boolean;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Surat Jalan" />
            <div className="flex items-start justify-between gap-3">
                <PageTitle
                    title="Detail Surat Jalan"
                    description={note.delivery_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/sales/delivery-notes">Daftar Surat Jalan</Link>
                </Button>
                {canPrintPreview && (
                    <Button asChild variant="outline">
                        <Link
                            href={`/sales/delivery-notes/${note.id}/print-preview`}
                        >
                            Print Preview
                        </Link>
                    </Button>
                )}
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">
                        PO / Customer
                    </p>
                    <p className="mt-1 font-semibold">
                        {note.external_po_number}
                    </p>
                    <p className="text-sm">{note.customer}</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal / status
                    </p>
                    <p className="mt-1">{formatDate(note.delivery_date)}</p>
                    <div className="mt-2">
                        <StatusBadge status={note.status} />
                    </div>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Kendaraan / pengemudi
                    </p>
                    <p className="mt-1">
                        {note.vehicle_details ?? '—'} /{' '}
                        {note.driver_name ?? '—'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Penerima tercatat
                    </p>
                    <p className="mt-1">{note.recipient_name ?? '—'}</p>
                </div>
            </section>
            <section className="panel p-5">
                <h2 className="mb-3 font-semibold">Rute pengiriman</h2>
                <dl className="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt className="text-xs text-muted-foreground">Asal</dt>
                        <dd className="mt-1">{note.origin_address}</dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Tujuan
                        </dt>
                        <dd className="mt-1">{note.destination_address}</dd>
                    </div>
                </dl>
            </section>
            <section className="panel p-5">
                <h2 className="mb-3 font-semibold">Item dan kuantitas</h2>
                <ul className="divide-y divide-divider">
                    {note.items.map((item) => (
                        <li
                            key={item.id}
                            className="flex justify-between gap-3 py-3 text-sm"
                        >
                            <span>{item.description}</span>
                            <span className="font-medium">
                                {item.quantity} {item.unit}
                            </span>
                        </li>
                    ))}
                </ul>
                {note.notes && (
                    <p className="mt-4 text-sm text-muted-foreground">
                        Catatan: {note.notes}
                    </p>
                )}
                <p className="mt-3 text-xs text-muted-foreground">
                    Recorded tidak sama dengan bukti penerimaan Customer.
                </p>
            </section>
            <SnapshotPanel
                title="Snapshot pengiriman"
                data={note.delivery_snapshot}
            />
            <SnapshotPanel title="Snapshot PO" data={note.po_snapshot} />
        </div>
    );
}

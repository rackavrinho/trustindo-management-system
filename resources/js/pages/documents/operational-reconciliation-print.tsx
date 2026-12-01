import {
    PrintDocumentLayout,
    type CompanyDocumentProfile,
} from '@/components/documents/print-document-layout';
import { formatDate } from '@/lib/sales-format';

type DeliveryNote = {
    reference: string;
    date: string;
    scheduleReference: string;
    quotationReference: string | null;
    driver: string | null;
    vehicle: string | null;
    origin: string | null;
    destination: string | null;
};

type ReconciliationDocument = {
    reference: string;
    customer: string;
    customerCode: string | null;
    deliveryNoteCount: number;
    scheduleCount: number;
    deliveryNotes: DeliveryNote[];
};

export default function OperationalReconciliationPrint({
    company,
    document,
}: {
    company: CompanyDocumentProfile;
    document: ReconciliationDocument;
}) {
    return (
        <PrintDocumentLayout
            title="Rekonsil Operational"
            company={company}
            backHref="/operational/reconciliations"
        >
            <div className="document-print-title">
                <div>
                    <p className="document-print-eyebrow">
                        OPERATIONAL RECONCILIATION
                    </p>
                    <h2>Rekonsil Perjalanan</h2>
                </div>
                <span className="document-print-stamp">PREVIEW</span>
            </div>
            <dl className="document-print-meta">
                <div>
                    <dt>No. Referensi Rekonsil</dt>
                    <dd>{document.reference}</dd>
                </div>
                <div>
                    <dt>Customer</dt>
                    <dd>
                        {document.customer}
                        {document.customerCode
                            ? ` (${document.customerCode})`
                            : ''}
                    </dd>
                </div>
                <div>
                    <dt>Catatan Surat Jalan Operational</dt>
                    <dd>{document.deliveryNoteCount}</dd>
                </div>
                <div>
                    <dt>Schedule yang direferensikan</dt>
                    <dd>{document.scheduleCount}</dd>
                </div>
            </dl>
            <h3 className="document-print-section-heading">
                Catatan perjalanan aktual
            </h3>
            {document.deliveryNotes.map((note) => (
                <section className="document-print-record" key={note.reference}>
                    <header>
                        <strong>{note.reference}</strong>
                        <span>{formatDate(note.date)}</span>
                    </header>
                    <p className="document-print-record-reference">
                        Schedule: {note.scheduleReference} · Quotation:{' '}
                        {note.quotationReference ?? '—'}
                    </p>
                    <dl className="document-print-meta">
                        <div>
                            <dt>Pengemudi tercatat</dt>
                            <dd>{note.driver ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Kendaraan tercatat</dt>
                            <dd>{note.vehicle ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Asal aktual</dt>
                            <dd>{note.origin ?? '—'}</dd>
                        </div>
                        <div>
                            <dt>Tujuan aktual</dt>
                            <dd>{note.destination ?? '—'}</dd>
                        </div>
                    </dl>
                </section>
            ))}
            <p className="document-print-disclaimer">
                Rekonsil ini mengelompokkan referensi Surat Jalan dan Schedule.
                Jumlah Schedule bukan jumlah perjalanan atau bukti penerimaan.
                Preview ini tidak menyatakan persetujuan, verifikasi tagihan,
                atau pembayaran dan tidak memuat tarif maupun nilai finansial.
            </p>
        </PrintDocumentLayout>
    );
}

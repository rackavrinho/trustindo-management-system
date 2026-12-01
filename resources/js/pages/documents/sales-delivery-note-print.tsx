import {
    PrintDocumentLayout,
    type CompanyDocumentProfile,
} from '@/components/documents/print-document-layout';
import { formatDate } from '@/lib/sales-format';

type DeliveryDocument = {
    id: number;
    reference: string;
    date: string;
    status: string;
    customer: string | null;
    customerCode: string | null;
    poNumber: string;
    origin: string;
    destination: string;
    vehicle: string | null;
    driver: string | null;
    recipient: string | null;
    notes: string | null;
    items: { description: string; quantity: string; unit: string }[];
};

export default function SalesDeliveryNotePrint({
    company,
    document,
}: {
    company: CompanyDocumentProfile;
    document: DeliveryDocument;
}) {
    return (
        <PrintDocumentLayout
            title="Surat Jalan Customer"
            company={company}
            backHref={`/sales/delivery-notes/${document.id}`}
        >
            <div className="document-print-title">
                <div>
                    <p className="document-print-eyebrow">
                        SURAT JALAN CUSTOMER
                    </p>
                    <h2>Catatan Pengiriman</h2>
                </div>
                <span className="document-print-stamp">PREVIEW</span>
            </div>
            <dl className="document-print-meta">
                <div>
                    <dt>No. Referensi</dt>
                    <dd>{document.reference}</dd>
                </div>
                <div>
                    <dt>Tanggal</dt>
                    <dd>{formatDate(document.date)}</dd>
                </div>
                <div>
                    <dt>Customer</dt>
                    <dd>
                        {document.customer ?? '—'}
                        {document.customerCode
                            ? ` (${document.customerCode})`
                            : ''}
                    </dd>
                </div>
                <div>
                    <dt>Customer PO</dt>
                    <dd>{document.poNumber}</dd>
                </div>
                <div>
                    <dt>Asal</dt>
                    <dd>{document.origin}</dd>
                </div>
                <div>
                    <dt>Tujuan</dt>
                    <dd>{document.destination}</dd>
                </div>
                <div>
                    <dt>Kendaraan</dt>
                    <dd>{document.vehicle ?? '—'}</dd>
                </div>
                <div>
                    <dt>Pengemudi</dt>
                    <dd>{document.driver ?? '—'}</dd>
                </div>
            </dl>
            <table className="document-print-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Deskripsi</th>
                        <th>Kuantitas</th>
                        <th>Satuan</th>
                    </tr>
                </thead>
                <tbody>
                    {document.items.map((item, index) => (
                        <tr key={`${index}-${item.description}`}>
                            <td>{index + 1}</td>
                            <td>{item.description}</td>
                            <td>{item.quantity}</td>
                            <td>{item.unit}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <p className="document-print-disclaimer">
                Penerima tercatat: {document.recipient ?? '—'}
            </p>
            {document.notes && (
                <p className="document-print-notes">
                    <strong>Catatan:</strong> {document.notes}
                </p>
            )}
            <p className="document-print-disclaimer">
                Status pencatatan: {document.status}. Catatan ini bukan bukti
                penerimaan Customer atau persetujuan.
            </p>
        </PrintDocumentLayout>
    );
}

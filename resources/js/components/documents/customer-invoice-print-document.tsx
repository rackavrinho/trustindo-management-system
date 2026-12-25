import {
    PrintDocumentLayout,
    type CompanyDocumentProfile,
} from '@/components/documents/print-document-layout';
import { formatDate, formatMoney } from '@/lib/sales-format';

export type CustomerInvoicePrintDocumentData = {
    id: number;
    reference: string;
    date: string;
    customer: string | null;
    customerCode: string | null;
    currency: string;
    totalAmount: string;
    purchaseOrders: {
        number: string;
        date: string | null;
        amountReference: string | null;
        currency: string | null;
    }[];
    reconciliations: { reference: string }[];
};

export function CustomerInvoicePrintDocument({
    company,
    document,
    template,
    context,
}: {
    company: CompanyDocumentProfile;
    document: CustomerInvoicePrintDocumentData;
    template: {
        heading: string;
        introduction: string | null;
        footer: string | null;
    };
    context: 'trading' | 'trucking';
}) {
    const contextLabel = context === 'trucking' ? 'Trucking' : 'Trading';

    return (
        <PrintDocumentLayout
            title={`Invoice Customer ${contextLabel}`}
            company={company}
            backHref={`/sales/customer-invoices/${document.id}`}
        >
            <div className="document-print-title">
                <div>
                    <p className="document-print-eyebrow">
                        CUSTOMER INVOICE · {contextLabel.toUpperCase()}
                    </p>
                    <h2>{template.heading}</h2>
                </div>
                <span className="document-print-stamp">DRAFT · PREVIEW</span>
            </div>
            {template.introduction !== null && template.introduction !== '' && (
                <p className="mb-4 whitespace-pre-line">
                    {template.introduction}
                </p>
            )}
            <dl className="document-print-meta">
                <div>
                    <dt>No. Referensi Draft</dt>
                    <dd>{document.reference}</dd>
                </div>
                <div>
                    <dt>Tanggal Draft</dt>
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
                    <dt>Status</dt>
                    <dd>DRAFT — belum diterbitkan</dd>
                </div>
            </dl>
            <h3 className="document-print-section-heading">
                Referensi Customer PO
            </h3>
            <table className="document-print-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Customer PO</th>
                        <th>Tanggal PO</th>
                        <th>Referensi nominal tersimpan</th>
                    </tr>
                </thead>
                <tbody>
                    {document.purchaseOrders.map((po, index) => (
                        <tr key={`${index}-${po.number}`}>
                            <td>{index + 1}</td>
                            <td>{po.number}</td>
                            <td>{po.date ? formatDate(po.date) : '—'}</td>
                            <td>
                                {po.amountReference && po.currency
                                    ? formatMoney(
                                          po.amountReference,
                                          po.currency,
                                      )
                                    : '—'}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            {context === 'trucking' && (
                <section className="document-print-references">
                    <h3 className="document-print-section-heading">
                        Referensi Rekonsil Operational
                    </h3>
                    <ul>
                        {document.reconciliations.map((item) => (
                            <li key={item.reference}>{item.reference}</li>
                        ))}
                    </ul>
                    <p className="document-print-disclaimer">
                        Referensi Rekonsil tidak menyalin atau mengalokasikan
                        nilai perjalanan ke Invoice.
                    </p>
                </section>
            )}
            <div className="document-print-total">
                <span>Nominal referensi invoice tersimpan</span>
                <strong>
                    {formatMoney(document.totalAmount, document.currency)}
                </strong>
            </div>
            <p className="document-print-disclaimer">
                Draft ini mempertahankan nominal dan mata uang yang tersimpan.
                Snapshot invoice saat ini tidak mencatat rincian item, subtotal,
                atau pajak; informasi tersebut tidak dihitung atau ditambahkan
                oleh preview. Nominal referensi bukan penilaian kelayakan
                penagihan.
            </p>
            <p className="document-print-disclaimer">
                Preview ini tidak menerbitkan invoice, mencatat pembayaran,
                membuat jurnal, mengirim email, atau mengubah referensi
                Rekonsil.
            </p>
            {template.footer !== null && template.footer !== '' && (
                <p className="mt-4 whitespace-pre-line">{template.footer}</p>
            )}
        </PrintDocumentLayout>
    );
}

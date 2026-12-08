import { CustomerInvoicePrintDocument } from '@/components/documents/customer-invoice-print-document';
import type { CompanyDocumentProfile } from '@/components/documents/print-document-layout';
import type { CustomerInvoicePrintDocumentData } from '@/components/documents/customer-invoice-print-document';

export default function SalesCustomerInvoiceTruckingPrint({
    company,
    document,
}: {
    company: CompanyDocumentProfile;
    document: CustomerInvoicePrintDocumentData;
}) {
    return (
        <CustomerInvoicePrintDocument
            company={company}
            document={document}
            context="trucking"
        />
    );
}

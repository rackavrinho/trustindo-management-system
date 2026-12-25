import { CustomerInvoicePrintDocument } from '@/components/documents/customer-invoice-print-document';
import type { CompanyDocumentProfile } from '@/components/documents/print-document-layout';
import type { CustomerInvoicePrintDocumentData } from '@/components/documents/customer-invoice-print-document';

export default function SalesCustomerInvoiceTruckingPrint({
    company,
    document,
    template,
}: {
    company: CompanyDocumentProfile;
    document: CustomerInvoicePrintDocumentData;
    template: {
        heading: string;
        introduction: string | null;
        footer: string | null;
    };
}) {
    return (
        <CustomerInvoicePrintDocument
            company={company}
            document={document}
            template={template}
            context="trucking"
        />
    );
}

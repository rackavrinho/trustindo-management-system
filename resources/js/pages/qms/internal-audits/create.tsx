import { InternalAuditForm } from '@/components/qms/internal-audit-form';

export default function CreateInternalAudit({
    departments,
    auditors,
    submissionToken,
}: {
    departments: { id: number; name: string }[];
    auditors: {
        id: number;
        name: string;
        department: string;
    }[];
    submissionToken: string;
}) {
    return (
        <InternalAuditForm
            mode="create"
            departments={departments}
            auditors={auditors}
            submissionToken={submissionToken}
        />
    );
}

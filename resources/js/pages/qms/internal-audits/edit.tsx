import { InternalAuditForm } from '@/components/qms/internal-audit-form';

type AuditValue = {
    id: number;
    audit_number: string;
    title: string;
    audit_type: string;
    department: { id: number; name: string };
    auditor: {
        id: number;
        name: string;
        department: string;
    } | null;
    scheduled_date: string;
    scope: string | null;
};

export default function EditInternalAudit({
    record,
    departments,
    auditors,
}: {
    record: AuditValue;
    departments: { id: number; name: string }[];
    auditors: {
        id: number;
        name: string;
        department: string;
    }[];
}) {
    return (
        <InternalAuditForm
            mode="edit"
            record={record}
            departments={departments}
            auditors={auditors}
        />
    );
}

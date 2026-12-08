import { StatusBadge } from '@/components/sales-records';

export function InternalAuditStatus({ status }: { status: string }) {
    return <StatusBadge status={status} />;
}

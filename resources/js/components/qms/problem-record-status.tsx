import { StatusBadge } from '@/components/sales-records';

export function ProblemRecordStatus({ status }: { status: string }) {
    const label =
        status === 'open'
            ? 'Terbuka'
            : status === 'in_progress'
              ? 'Ditangani'
              : status === 'completed'
                ? 'Selesai'
                : status;
    return <StatusBadge status={label} />;
}

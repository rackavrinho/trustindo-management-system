import { HrgaRecordIndex } from '@/components/hrga-record-index';
import type { HrgaListRecord } from '@/components/hrga-record-index';
import type { Paginated } from '@/components/workspace';

type RawRecord = Omit<HrgaListRecord, 'first_date' | 'label'> & {
    start_date: string;
    end_date: string;
    leave_type: string;
};
export default function LeaveIndex(props: {
    records: Paginated<RawRecord>;
    summary: { total: number };
    filters: {
        search: string;
        employee_id: number | '';
        department_id: number | '';
        from: string;
        to: string;
    };
    employees: {
        id: number;
        employee_number: string | null;
        name: string;
        department_id: number;
    }[];
    departments: { id: number; name: string }[];
    canCreate: boolean;
    canUpdate: boolean;
}) {
    const records: Paginated<HrgaListRecord> = {
        ...props.records,
        data: props.records.data.map((record) => ({
            ...record,
            first_date: record.start_date,
            label: `${record.leave_type} · sampai ${record.end_date}`,
        })),
    };
    return <HrgaRecordIndex kind="leave" {...props} records={records} />;
}

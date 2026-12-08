import { HrgaRecordIndex } from '@/components/hrga-record-index';
import type { HrgaListRecord } from '@/components/hrga-record-index';
import type { Paginated } from '@/components/workspace';

type RawRecord = Omit<HrgaListRecord, 'first_date' | 'label'> & {
    attendance_date: string;
    check_in_at: string | null;
    check_out_at: string | null;
};
export default function AttendanceIndex(props: {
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
            first_date: record.attendance_date,
            label:
                [
                    record.check_in_at ? `Masuk ${record.check_in_at}` : null,
                    record.check_out_at
                        ? `Keluar ${record.check_out_at}`
                        : null,
                ]
                    .filter(Boolean)
                    .join(' · ') || 'Waktu belum dicatat',
        })),
    };
    return <HrgaRecordIndex kind="attendance" {...props} records={records} />;
}

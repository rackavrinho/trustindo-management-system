import { HrgaRecordForm } from '@/components/hrga-record-form';

type Record = {
    id: number;
    employee_id: number;
    employee: string;
    employee_number: string | null;
    attendance_date: string;
    check_in_at: string | null;
    check_out_at: string | null;
    notes: string | null;
};
export default function AttendanceEdit(props: { record: Record }) {
    return <HrgaRecordForm kind="attendance" mode="edit" {...props} />;
}

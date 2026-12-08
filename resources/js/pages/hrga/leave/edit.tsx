import { HrgaRecordForm } from '@/components/hrga-record-form';

type Record = {
    id: number;
    employee: string;
    employee_number: string | null;
    leave_type: string;
    start_date: string;
    end_date: string;
    notes: string | null;
};
export default function LeaveEdit(props: { record: Record }) {
    return <HrgaRecordForm kind="leave" mode="edit" {...props} />;
}

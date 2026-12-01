import { HrgaRecordForm } from '@/components/hrga-record-form';

export default function AttendanceCreate(props: {
    employees: {
        id: number;
        employee_number: string | null;
        name: string;
        department_id: number;
    }[];
    submissionToken: string;
}) {
    return <HrgaRecordForm kind="attendance" mode="create" {...props} />;
}

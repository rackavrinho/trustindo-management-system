import {
    ProblemRecordForm,
    type ProblemValue,
} from '@/components/qms/problem-record-form';

export default function EditProblemRecord(props: {
    departments: { id: number; name: string }[];
    employees: {
        id: number;
        name: string;
        department_id: number;
        historical_assignment: boolean;
    }[];
    record: ProblemValue;
}) {
    return <ProblemRecordForm mode="edit" {...props} />;
}

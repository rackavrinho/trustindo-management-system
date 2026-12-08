import { ProblemRecordForm } from '@/components/qms/problem-record-form';

export default function CreateProblemRecord(props: {
    departments: { id: number; name: string }[];
    employees: {
        id: number;
        name: string;
        department_id: number;
        historical_assignment: boolean;
    }[];
    submissionToken: string;
    defaultDepartmentId: number | null;
}) {
    return <ProblemRecordForm mode="create" {...props} />;
}

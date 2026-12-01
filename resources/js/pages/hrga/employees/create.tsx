import { EmployeeForm } from './employee-form';

export default function EmployeeCreate(props: {
    departments: { id: number; name: string }[];
    positions: { id: number; department_id: number; name: string }[];
}) {
    return <EmployeeForm mode="create" {...props} />;
}

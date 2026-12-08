import { EmployeeForm } from './employee-form';

type Employee = {
    id: number;
    employee_number: string | null;
    name: string;
    department_id: number;
    department: string;
    position_id: number | null;
    position: string | null;
    join_date: string | null;
};
export default function EmployeeEdit(props: {
    employee: Employee;
    departments: { id: number; name: string }[];
    positions: { id: number; department_id: number; name: string }[];
}) {
    return <EmployeeForm mode="edit" {...props} />;
}

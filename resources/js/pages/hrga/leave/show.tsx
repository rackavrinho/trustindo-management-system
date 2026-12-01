import { HrgaRecordShow } from '@/components/hrga-record-show';

type Record = {
    id: number;
    employee: string;
    employee_number: string | null;
    department: string;
    employee_status: string;
    leave_type: string;
    start_date: string;
    end_date: string;
    notes: string | null;
    creator: string;
    created_at: string;
};
export default function LeaveShow({
    record,
    canUpdate,
}: {
    record: Record;
    canUpdate: boolean;
}) {
    return (
        <HrgaRecordShow
            kind="leave"
            id={record.id}
            title={`Catatan cuti ${record.employee}`}
            description="Catatan ini bersifat administratif dan tidak menyatakan cuti telah disetujui."
            employee={record.employee}
            employeeNumber={record.employee_number}
            department={record.department}
            employeeStatus={record.employee_status}
            values={[
                { label: 'Jenis cuti', value: record.leave_type },
                { label: 'Tanggal mulai', value: record.start_date },
                { label: 'Tanggal akhir', value: record.end_date },
            ]}
            notes={record.notes}
            creator={record.creator}
            createdAt={record.created_at}
            canUpdate={canUpdate}
        />
    );
}

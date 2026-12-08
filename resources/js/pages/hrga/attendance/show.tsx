import { HrgaRecordShow } from '@/components/hrga-record-show';

type Record = {
    id: number;
    employee_id: number;
    employee: string;
    employee_number: string | null;
    department: string;
    employee_status: string;
    attendance_date: string;
    check_in_at: string | null;
    check_out_at: string | null;
    notes: string | null;
    creator: string;
    created_at: string;
};
export default function AttendanceShow({
    record,
    canUpdate,
}: {
    record: Record;
    canUpdate: boolean;
}) {
    return (
        <HrgaRecordShow
            kind="attendance"
            id={record.id}
            title={`Presensi ${record.employee}`}
            description="Catatan manual; bukan perhitungan payroll atau bukti approval."
            employee={record.employee}
            employeeNumber={record.employee_number}
            department={record.department}
            employeeStatus={record.employee_status}
            values={[
                { label: 'Tanggal presensi', value: record.attendance_date },
                {
                    label: 'Check-in (Asia/Jakarta)',
                    value: record.check_in_at ?? 'Belum dicatat',
                },
                {
                    label: 'Check-out (Asia/Jakarta)',
                    value: record.check_out_at ?? 'Belum dicatat',
                },
            ]}
            notes={record.notes}
            creator={record.creator}
            createdAt={record.created_at}
            canUpdate={canUpdate}
        />
    );
}

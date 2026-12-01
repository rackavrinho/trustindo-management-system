import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { PageTitle } from '@/components/workspace';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type RecordValue = {
    id: number;
    employee: string;
    employee_number: string | null;
    department: string;
    employee_status: string;
    training_name?: string;
    provider?: string | null;
    start_date?: string;
    end_date?: string | null;
    scheduled_date?: string;
    completed_date?: string | null;
    notes?: string | null;
    creator: string;
    created_at: string;
};
export function HrgaDevelopmentShow({
    kind,
    record,
    canUpdate,
}: {
    kind: 'training' | 'medical';
    record: RecordValue;
    canUpdate: boolean;
}) {
    const training = kind === 'training';
    const base = training ? '/hr-ga/training' : '/hr-ga/medical';
    const title = training ? 'Training Karyawan' : 'Medical';
    const fields = training
        ? [
              ['Nama training', record.training_name],
              ['Penyelenggara', record.provider],
              ['Tanggal mulai', record.start_date],
              ['Tanggal akhir', record.end_date],
              ['Catatan administratif', record.notes],
          ]
        : [
              ['Tanggal dijadwalkan', record.scheduled_date],
              ['Tanggal selesai', record.completed_date],
              [
                  'Keterangan',
                  'Metadata administratif saja; bukan penilaian kesehatan atau kelayakan kerja.',
              ],
          ];
    return (
        <div className="mx-auto max-w-4xl space-y-6">
            <Head title={`${title} #${record.id}`} />
            <div className="flex items-center justify-between">
                <Link
                    href={base}
                    className="inline-flex items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>
                {canUpdate && (
                    <Button asChild variant="outline">
                        <Link href={`${base}/${record.id}/edit`}>
                            <Pencil className="size-4" />
                            Koreksi
                        </Link>
                    </Button>
                )}
            </div>
            <PageTitle
                title={`${title} #${record.id}`}
                description="Catatan administratif; status atau kesimpulan bisnis tidak diturunkan otomatis."
            />
            <Card>
                <CardHeader>
                    <CardTitle>Informasi karyawan</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    <Item label="Nama" value={record.employee} />
                    <Item
                        label="Nomor karyawan"
                        value={record.employee_number}
                    />
                    <Item label="Department" value={record.department} />
                    <Item
                        label="Status Employee saat ini"
                        value={record.employee_status}
                    />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle>Detail catatan</CardTitle>
                </CardHeader>
                <CardContent className="grid gap-4 sm:grid-cols-2">
                    {fields.map(([label, value]) => (
                        <Item key={label} label={label ?? ''} value={value} />
                    ))}
                    <Item label="Dicatat oleh" value={record.creator} />
                    <Item label="Tanggal dicatat" value={record.created_at} />
                </CardContent>
            </Card>
        </div>
    );
}
function Item({ label, value }: { label: string; value?: string | null }) {
    return (
        <div>
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="font-medium whitespace-pre-wrap">{value || '—'}</p>
        </div>
    );
}

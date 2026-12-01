import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, PageTitle } from '@/components/workspace';

type Note = {
    id: number;
    delivery_uuid: string;
    delivery_date: string;
    customer_id: number;
    customer: string | null;
    schedule_reference: string | null;
};
export default function OperationalReconciliationCreate({
    deliveryNotes,
}: {
    deliveryNotes: Note[];
}) {
    const form = useForm({ delivery_note_ids: [] as string[] });
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post('/operational/reconciliations', { preserveScroll: true });
    };
    return (
        <div className="space-y-6">
            <Head title="Catat Rekonsil Operational" />
            <PageTitle
                title="Catat Rekonsil Operational"
                description="Pilih satu atau beberapa Surat Jalan dengan Customer yang sama."
            />
            <form className="panel max-w-3xl space-y-5 p-5" onSubmit={submit}>
                <Errors errors={form.errors} />
                <select
                    multiple
                    className="field min-h-48 w-full"
                    value={form.data.delivery_note_ids}
                    onChange={(event) =>
                        form.setData(
                            'delivery_note_ids',
                            Array.from(
                                event.target.selectedOptions,
                                (option) => option.value,
                            ),
                        )
                    }
                >
                    {deliveryNotes.map((note) => (
                        <option key={note.id} value={note.id}>
                            {note.delivery_uuid} · {note.delivery_date} ·{' '}
                            {note.customer} ·{' '}
                            {note.schedule_reference ?? 'Schedule'}
                        </option>
                    ))}
                </select>
                <p className="text-sm text-muted-foreground">
                    Rekonsil ini hanya mencatat referensi dokumen, bukan
                    persetujuan, bukti penerimaan resmi, atau nilai tagihan.
                </p>
                <div className="flex justify-between">
                    <Button asChild variant="outline">
                        <Link href="/operational/reconciliations">Kembali</Link>
                    </Button>
                    <Button
                        disabled={
                            form.processing ||
                            !form.data.delivery_note_ids.length
                        }
                    >
                        Simpan Rekonsil
                    </Button>
                </div>
            </form>
        </div>
    );
}

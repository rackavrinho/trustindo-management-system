import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
import { formatDate } from '@/lib/sales-format';

type Movement = {
    movement_uuid: string;
    bank_name: string;
    account_number_masked: string;
    transaction_date: string;
    direction: string;
    amount: string;
    currency: string;
    transaction_reference: string | null;
    source_description: string;
    verification_status: string;
    matching_status: string;
    created_by_name_snapshot: string;
    created_department_name_snapshot: string | null;
    created_department_code_snapshot: string | null;
    created_at: string;
};
function amount(value: string): string {
    const [integer, fraction] = value.split('.');
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')}${fraction ? `,${fraction}` : ''}`;
}

export default function ReconciliationShow({
    movement,
}: {
    movement: Movement;
}) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Referensi Mutasi" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Referensi Mutasi"
                    description={movement.movement_uuid}
                />
                <Button asChild variant="outline">
                    <Link href="/accounting/reconciliation">
                        Daftar Rekonsiliasi
                    </Link>
                </Button>
            </div>
            <section className="panel grid gap-4 p-5 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-xs text-muted-foreground">Rekening</p>
                    <p className="mt-1 font-semibold">
                        {movement.bank_name} ·{' '}
                        <span className="font-mono">
                            {movement.account_number_masked}
                        </span>
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal transaksi
                    </p>
                    <p className="mt-1">
                        {formatDate(movement.transaction_date)}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Arah mutasi</p>
                    <p className="mt-1">
                        {movement.direction === 'inflow'
                            ? 'Uang masuk'
                            : 'Uang keluar'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Nominal</p>
                    <p className="mt-1 text-lg font-bold">
                        {movement.currency} {amount(movement.amount)}
                    </p>
                </div>
            </section>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2">
                <div>
                    <p className="text-xs text-muted-foreground">
                        Status verifikasi
                    </p>
                    <p className="mt-1 font-semibold">Belum diverifikasi</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Status pencocokan
                    </p>
                    <p className="mt-1 font-semibold">Belum dicocokkan</p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Referensi transaksi
                    </p>
                    <p className="mt-1 break-all">
                        {movement.transaction_reference || '—'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Dicatat oleh
                    </p>
                    <p className="mt-1">
                        {movement.created_by_name_snapshot}
                        {movement.created_department_name_snapshot
                            ? ` · ${movement.created_department_name_snapshot} (${movement.created_department_code_snapshot})`
                            : ''}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {formatDate(movement.created_at)}
                    </p>
                </div>
                <div className="sm:col-span-2">
                    <p className="text-xs text-muted-foreground">
                        Keterangan sumber
                    </p>
                    <p className="mt-1 break-words whitespace-pre-wrap">
                        {movement.source_description}
                    </p>
                </div>
            </section>
            <p className="text-sm text-muted-foreground">
                Ini adalah referensi manual dan bukan konfirmasi mutasi bank
                yang sebenarnya. Tidak ada aksi untuk mengubah status atau
                mencocokkan transaksi.
            </p>
        </div>
    );
}

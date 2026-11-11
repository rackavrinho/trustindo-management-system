import { Head, Link } from '@inertiajs/react';
import { FilePlus2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { SnapshotPanel } from '@/components/sales-records';
import { PageTitle } from '@/components/workspace';
import {
    formatDate,
    formatMarkupPercent,
    formatMoney,
    statusLabel,
} from '@/lib/sales-format';

type Row = {
    id: number;
    calculation_uuid: string;
    transaction_name: string;
    customer: string | null;
    status: string;
    currency: string;
    total_capital: string;
    selling_price: string;
    created_at: string;
};
type Calculation = Row & {
    customer_id: number | null;
    created_by_id: number;
    input_snapshot: Record<string, unknown>;
    items_snapshot: Record<string, unknown>;
    costs_snapshot: Record<string, unknown>;
    result_snapshot: Record<string, unknown>;
    recalculated_from_id: number | null;
};
type Props = {
    calculation: Calculation;
    history: Row[];
    statuses: Record<string, string>;
    canCreateQuotation: boolean;
};

export default function TradingShow({
    calculation,
    history,
    statuses,
    canCreateQuotation,
}: Props) {
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Kalkulasi Trading" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Kalkulasi Trading"
                    description={`Snapshot ${calculation.calculation_uuid}`}
                />
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href="/sales/trading">Daftar</Link>
                    </Button>
                    {canCreateQuotation && (
                        <Button asChild>
                            <Link
                                href={`/sales/quotations/create?source_type=trading&source_id=${calculation.id}`}
                            >
                                <FilePlus2 className="mr-2 size-4" />
                                Buat Draft Quotation
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            <section className="panel grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-3">
                <div>
                    <p className="text-xs text-muted-foreground">
                        Nama transaksi
                    </p>
                    <p className="mt-1 font-semibold">
                        {calculation.transaction_name}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Kalkulasi · {calculation.calculation_uuid}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">
                        {calculation.customer ?? 'Tanpa Customer'}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal dibuat / status
                    </p>
                    <p className="mt-1">{formatDate(calculation.created_at)}</p>
                    <p className="mt-1">
                        <span className="rounded-full border border-divider px-2.5 py-1 text-xs">
                            {statuses[calculation.status] ??
                                statusLabel(calculation.status)}
                        </span>
                    </p>
                    <p className="mt-2 text-xs text-muted-foreground">
                        Transisi approval belum diaktifkan.
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Total modal · {calculation.currency}
                    </p>
                    <p className="mt-1 font-semibold">
                        {formatMoney(
                            calculation.total_capital,
                            calculation.currency,
                        )}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Harga jual · {calculation.currency}
                    </p>
                    <p className="mt-1 text-lg font-bold">
                        {formatMoney(
                            calculation.selling_price,
                            calculation.currency,
                        )}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        Markup{' '}
                        {formatMarkupPercent(
                            calculation.result_snapshot.markup_percent,
                        )}
                        % (asumsi sementara)
                    </p>
                </div>
            </section>
            <section className="panel p-5">
                <h2 className="mb-3 font-semibold">Riwayat kalkulasi</h2>
                <ol className="space-y-2">
                    {history.map((item) => (
                        <li
                            key={item.id}
                            className="flex flex-wrap justify-between gap-2 rounded-lg border border-divider p-3 text-sm"
                        >
                            <Link
                                className="font-medium text-primary hover:underline"
                                href={`/sales/trading/${item.id}`}
                            >
                                {item.transaction_name} ·{' '}
                                {item.calculation_uuid.slice(0, 8)}
                            </Link>
                            <span>
                                {statusLabel(item.status)} ·{' '}
                                {formatMoney(item.selling_price, item.currency)}{' '}
                                · {formatDate(item.created_at)}
                            </span>
                            {item.id === calculation.id && (
                                <span className="text-muted-foreground">
                                    Snapshot ini
                                </span>
                            )}
                        </li>
                    ))}
                </ol>
            </section>
            <SnapshotPanel
                title="Input snapshot"
                data={calculation.input_snapshot}
            />
            <SnapshotPanel
                title="Rincian item"
                data={calculation.items_snapshot}
            />
            <SnapshotPanel
                title="Biaya tambahan"
                data={calculation.costs_snapshot}
            />
            <SnapshotPanel
                title="Hasil kalkulasi"
                data={calculation.result_snapshot}
            />
        </div>
    );
}

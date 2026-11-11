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
    customer: string | null;
    vehicle_unit: string;
    pickup: string | null;
    destination_count: number;
    currency: string;
    total_capital: string;
    selling_price: string;
    created_at: string;
};
type Calculation = Row & {
    customer_id: number | null;
    created_by_id: number;
    status: string;
    input_snapshot: Record<string, unknown>;
    cost_breakdown_snapshot: Record<string, unknown>;
    result_snapshot: Record<string, unknown>;
    recalculated_from_id: number | null;
};
type Props = {
    calculation: Calculation;
    history: Row[];
    canCreateQuotation: boolean;
};

export default function TruckingShow({
    calculation,
    history,
    canCreateQuotation,
}: Props) {
    const input = calculation.input_snapshot;
    const pickup = input.pickup as { name?: string } | undefined;
    return (
        <div className="min-w-0 space-y-6">
            <Head title="Detail Kalkulasi Trucking" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Detail Kalkulasi Trucking"
                    description={`Snapshot ${calculation.calculation_uuid}`}
                />
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <Link href="/sales/trucking">Daftar</Link>
                    </Button>
                    {canCreateQuotation && (
                        <Button asChild>
                            <Link
                                href={`/sales/quotations/create?source_type=trucking&source_id=${calculation.id}`}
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
                    <p className="text-xs text-muted-foreground">Customer</p>
                    <p className="mt-1 font-semibold">
                        {calculation.customer ?? 'Tanpa Customer'}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Kalkulasi · {calculation.calculation_uuid}
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Kendaraan & rute
                    </p>
                    <p className="mt-1 font-semibold">
                        {calculation.vehicle_unit}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {pickup?.name ?? 'Pickup'} ·{' '}
                        {calculation.destination_count} tujuan
                    </p>
                </div>
                <div>
                    <p className="text-xs text-muted-foreground">
                        Tanggal dibuat / status
                    </p>
                    <p className="mt-1">{formatDate(calculation.created_at)}</p>
                    <p className="mt-1 text-sm">
                        {statusLabel(calculation.status)}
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
                        Harga jual snapshot · {calculation.currency}
                    </p>
                    <p className="mt-1 text-lg font-bold">
                        {formatMoney(
                            calculation.selling_price,
                            calculation.currency,
                        )}
                    </p>
                    <p className="text-sm text-muted-foreground">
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
                                href={`/sales/trucking/${item.id}`}
                            >
                                {item.calculation_uuid}
                            </Link>
                            <span>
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
                <p className="mt-3 text-xs text-muted-foreground">
                    Harga dan rincian berasal dari snapshot backend. Markup
                    Trucking adalah asumsi bisnis sementara.
                </p>
            </section>
            <SnapshotPanel
                title="Input snapshot"
                data={calculation.input_snapshot}
            />
            <SnapshotPanel
                title="Rincian biaya"
                data={calculation.cost_breakdown_snapshot}
            />
            <SnapshotPanel
                title="Hasil kalkulasi"
                data={calculation.result_snapshot}
            />
        </div>
    );
}

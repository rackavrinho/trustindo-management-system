import { Head, usePage } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import type { Auth } from '@/types/auth';

type Department = { id: number; name: string };
type Metric = { label: string; count: number };
type SummarySection = { name: string; metrics: Metric[] };
type Activity = {
    id: number;
    type: string;
    status: string | null;
    created_at: string;
};

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    released: 'Dirilis',
    recorded: 'Tercatat',
    submitted: 'Diajukan',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    scheduled: 'Terjadwal',
    in_progress: 'Berlangsung',
    completed: 'Selesai',
    open: 'Terbuka',
};

export default function Dashboard({
    summary,
    activities,
    departments,
}: {
    summary: SummarySection[];
    activities: Activity[];
    departments: Department[];
}) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const dashboardScope =
        auth.scope === 'Seluruh perusahaan'
            ? auth.scope
            : departments.map((department) => department.name).join(', ') ||
              'Tidak ada Department dalam cakupan akses';

    return (
        <div className="space-y-4 sm:space-y-5">
            <Head title="Dashboard" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="type-page-title tracking-tight text-foreground">
                        Dashboard
                    </h1>
                    <p className="mt-1 text-[13px] text-muted-foreground">
                        Ringkasan aktivitas bisnis sesuai Department dan hak
                        akses Anda.
                    </p>
                </div>
                <div className="rounded-lg border border-border bg-card px-3 py-2 text-xs text-muted-foreground">
                    <span className="font-medium">
                        {new Date().toLocaleDateString('id-ID', {
                            timeZone: 'Asia/Jakarta',
                            day: 'numeric',
                            month: 'long',
                            year: 'numeric',
                        })}
                    </span>
                    <span className="ml-2 text-muted-foreground">
                        · {dashboardScope}
                    </span>
                </div>
            </div>

            <section className="brand-hero relative flex min-h-[96px] w-full flex-col justify-center overflow-hidden rounded-2xl px-6 py-5 sm:px-7">
                <div className="pointer-events-none absolute -top-20 -right-5 size-64 rounded-full border border-border/60 shadow-[0_0_0_30px_rgba(0,0,0,.015),0_0_0_60px_rgba(0,0,0,.015)]" />
                <h2 className="relative text-2xl font-bold tracking-tight">
                    Selamat datang kembali!
                </h2>
            </section>

            {summary.length > 0 ? (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {summary.map((section) => (
                        <section
                            className="panel min-w-0 p-4 sm:p-5"
                            key={section.name}
                        >
                            <h2 className="type-section-title">
                                {section.name}
                            </h2>
                            <div className="mt-3 grid grid-cols-2 gap-3">
                                {section.metrics.map((metric) => (
                                    <div
                                        className="min-w-0 rounded-lg border border-border bg-card px-3 py-3"
                                        key={metric.label}
                                    >
                                        <p className="truncate text-xs text-muted-foreground">
                                            {metric.label}
                                        </p>
                                        <p className="type-kpi mt-1 text-foreground">
                                            {metric.count.toLocaleString(
                                                'id-ID',
                                            )}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            ) : (
                <p className="rounded-lg border border-border bg-card px-4 py-8 text-center text-sm text-muted-foreground">
                    Belum ada ringkasan modul yang dapat ditampilkan pada
                    cakupan akses Anda.
                </p>
            )}

            <section className="panel min-w-0 p-4 sm:p-5">
                <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 className="type-section-title">
                            Aktivitas Bisnis Terbaru
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Dokumen terbaru yang dapat Anda akses.
                        </p>
                    </div>
                    <span className="text-xs text-muted-foreground">
                        {activities.length.toLocaleString('id-ID')} aktivitas
                    </span>
                </div>
                {activities.length > 0 ? (
                    <div className="divide-y divide-divider">
                        {activities.map((activity) => (
                            <div
                                className="flex min-w-0 items-center gap-3 py-3"
                                key={`${activity.type}-${activity.id}`}
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                                    <FileText aria-hidden="true" size={15} />
                                </span>
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-sm font-medium">
                                        {activity.type} #{activity.id}
                                    </span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">
                                        {new Date(
                                            activity.created_at,
                                        ).toLocaleString('id-ID', {
                                            timeZone: 'Asia/Jakarta',
                                            dateStyle: 'medium',
                                            timeStyle: 'short',
                                        })}
                                    </span>
                                </span>
                                {activity.status && (
                                    <span className="shrink-0 rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground">
                                        {statusLabels[activity.status] ??
                                            activity.status}
                                    </span>
                                )}
                            </div>
                        ))}
                    </div>
                ) : (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        Belum ada aktivitas bisnis pada cakupan akses Anda.
                    </p>
                )}
            </section>
        </div>
    );
}

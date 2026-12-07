import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRight,
    BriefcaseBusiness,
    CheckCircle2,
    Clock3,
    FileText,
    Sparkles,
} from 'lucide-react';
import type { Paginated } from '@/components/workspace';
import type { Auth } from '@/types/auth';

type Work = {
    id: number;
    reference: string;
    title: string;
    department: string;
    assignee: string;
    status: string;
    is_demo: boolean;
};
type Stats = {
    active: number;
    waiting: number;
    completedToday: number;
    attention: number;
};
const labels: Record<string, string> = {
    ACTIVE: 'Aktif',
    WAITING: 'Menunggu persetujuan',
    COMPLETED: 'Selesai',
    ATTENTION: 'Perlu perhatian',
};
export default function Dashboard({
    items,
    stats,
    hasDemo,
}: {
    items: Paginated<Work>;
    stats: Stats;
    hasDemo: boolean;
}) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const cards = [
        {
            label: 'Tugas aktif',
            value: stats.active,
            hint: 'Di seluruh departemen',
            icon: BriefcaseBusiness,
            color: 'var(--kpi-icon-task)',
            wash: 'var(--kpi-icon-task-bg)',
        },
        {
            label: 'Menunggu approval',
            value: stats.waiting,
            hint: 'Perlu persetujuan',
            icon: Clock3,
            color: 'var(--kpi-icon-approval)',
            wash: 'var(--kpi-icon-approval-bg)',
        },
        {
            label: 'Selesai hari ini',
            value: stats.completedToday,
            hint: 'Pekerjaan diselesaikan',
            icon: CheckCircle2,
            color: 'var(--kpi-icon-completed)',
            wash: 'var(--kpi-icon-completed-bg)',
        },
        {
            label: 'Perlu perhatian',
            value: stats.attention,
            hint: 'Prioritas untuk ditinjau',
            icon: AlertTriangle,
            color: 'var(--kpi-icon-attention)',
            wash: 'var(--kpi-icon-attention-bg)',
        },
    ];
    const pending = items.data.filter((item) => item.status === 'WAITING');
    const recent = [...items.data].slice(0, 4);
    return (
        <div className="space-y-4 sm:space-y-5">
            <Head title="Dashboard" />
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="type-page-title tracking-tight text-foreground">
                        Dashboard Overview
                    </h1>
                    <p className="mt-1 text-[13px] text-muted-foreground sm:text-[13px]">
                        Pantau aktivitas bisnis dan AI seluruh departemen dalam
                        satu workspace.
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
                        · {auth.scope}
                    </span>
                </div>
            </div>
            {hasDemo && (
                <p className="status-warning status-warning-bg rounded-lg border border-border px-3 py-2 text-xs">
                    Data demo · Untuk validasi MVP
                </p>
            )}
            <section className="brand-hero relative flex min-h-[174px] w-full flex-col justify-center overflow-hidden rounded-2xl px-6 py-5 sm:px-7">
                <div className="pointer-events-none absolute -top-20 -right-5 size-64 rounded-full border border-border/60 shadow-[0_0_0_30px_rgba(0,0,0,.015),0_0_0_60px_rgba(0,0,0,.015)]" />
                <p className="relative mb-2 flex items-center gap-2 text-xs font-bold tracking-[.2em] text-muted-foreground">
                    <span className="size-1.5 rounded-full bg-emerald-400" />{' '}
                    TRUSTINDO AI · COMMAND CENTER
                </p>
                <h2 className="relative text-2xl font-bold tracking-tight">
                    Selamat datang kembali!{' '}
                    <Sparkles className="mb-1 inline size-5 text-primary" />
                </h2>
                <p className="relative mt-1 max-w-lg text-[13px] leading-5 text-muted-foreground">
                    Satu ruang kerja untuk memonitor pekerjaan, mempercepat
                    koordinasi, dan mengeksplorasi kemampuan AI perusahaan.
                </p>
                {auth.canViewAiManager && (
                    <Link
                        href="/ai"
                        prefetch="hover"
                        className="relative mt-4 inline-flex w-fit items-center gap-1.5 rounded-lg bg-muted px-3 py-2 text-xs font-semibold text-foreground hover:bg-accent"
                    >
                        Buka AI Manager <ArrowRight size={13} />
                    </Link>
                )}
            </section>
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                {cards.map(
                    ({ label, value, hint, icon: Icon, color, wash }) => (
                        <div
                            className="panel min-h-[112px] p-4 sm:p-5"
                            key={label}
                        >
                            <div className="flex items-start justify-between">
                                <span className="text-xs font-medium text-muted-foreground">
                                    {label}
                                </span>
                                <span
                                    className="flex size-8 items-center justify-center rounded-lg"
                                    style={{ backgroundColor: wash, color }}
                                >
                                    <Icon size={16} />
                                </span>
                            </div>
                            <div className="mt-2 flex items-end justify-between">
                                <b className="type-kpi tracking-tight text-foreground">
                                    {value.toString().padStart(2, '0')}
                                </b>
                                <span className="hidden text-[13px] text-muted-foreground sm:inline">
                                    {hint}
                                </span>
                            </div>
                        </div>
                    ),
                )}
            </div>
            <div className="grid gap-4 xl:grid-cols-2">
                <section className="panel p-4 sm:p-5">
                    <div className="mb-3 flex items-start justify-between">
                        <div>
                            <h2 className="type-section-title">
                                Menunggu Persetujuan
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Pekerjaan pada daftar saat ini yang perlu tindak
                                lanjut
                            </p>
                        </div>
                        <span className="text-xs font-semibold text-primary">
                            {pending.length.toString().padStart(2, '0')}
                        </span>
                    </div>
                    {pending.length ? (
                        <div className="divide-y divide-divider">
                            {pending.slice(0, 4).map((item) => (
                                <div
                                    key={item.id}
                                    className="flex items-center gap-3 py-3"
                                >
                                    <span className="flex size-8 items-center justify-center rounded-lg bg-accent text-primary">
                                        <FileText size={15} />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <b className="block truncate text-xs">
                                            {item.title}
                                        </b>
                                        <small className="mt-1 block truncate text-[13px] text-muted-foreground">
                                            {item.department} · {item.reference}
                                            {item.is_demo ? ' · Demo' : ''}
                                        </small>
                                    </span>
                                    <span className="status-warning status-warning-bg rounded-md px-2 py-1 text-xs font-semibold">
                                        Pending
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="rounded-lg bg-muted px-3 py-6 text-center text-xs text-muted-foreground">
                            Tidak ada pekerjaan menunggu pada halaman ini.
                        </p>
                    )}
                    <p className="mt-2 border-t border-divider pt-3 text-[13px] text-muted-foreground">
                        Approval mengikuti daftar dan filter pekerjaan Anda.
                    </p>
                </section>
                <section className="panel p-4 sm:p-5">
                    <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 className="type-section-title">
                                Aktivitas Terbaru
                            </h2>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Ringkasan dari pekerjaan pada halaman ini
                                {hasDemo ? ' · termasuk data demo' : ''}
                            </p>
                        </div>
                        <span className="text-[13px] text-muted-foreground">
                            {recent.length} pekerjaan
                        </span>
                    </div>
                    {recent.length ? (
                        <div className="divide-y divide-divider">
                            {recent.map((item) => (
                                <div
                                    key={item.id}
                                    className="flex items-center gap-3 py-3"
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                                        <FileText size={15} />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <b className="block truncate text-xs">
                                            {item.title}
                                        </b>
                                        <small className="mt-1 block truncate text-[13px] text-muted-foreground">
                                            {item.reference}
                                            {item.is_demo
                                                ? ' · Demo'
                                                : ' · ' + item.assignee}
                                        </small>
                                    </span>
                                    <span className="hidden text-[13px] text-muted-foreground sm:block">
                                        {item.department}
                                    </span>
                                    <span className="rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground">
                                        {labels[item.status] ?? item.status}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="py-8 text-center text-xs text-muted-foreground">
                            Belum ada aktivitas pada cakupan akses Anda.
                        </p>
                    )}
                </section>
            </div>
        </div>
    );
}

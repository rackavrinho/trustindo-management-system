import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCheck,
    Clock3,
    ListTodo,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import { Agents, PageTitle, Pagination } from '@/components/workspace';
import type { Department, Paginated } from '@/components/workspace';

type Work = {
    id: number;
    reference: string;
    title: string;
    department: string;
    assignee: string;
    status: string;
    due_at: string;
    is_demo: boolean;
};
type Stats = {
    active: number;
    waiting: number;
    completed: number;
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
    departments,
    filters,
    hasDemo,
}: {
    items: Paginated<Work>;
    stats: Stats;
    departments: Department[];
    filters: { search?: string; status?: string };
    hasDemo: boolean;
}) {
    const { auth } = usePage().props;
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const cards = [
        {
            label: 'Pekerjaan aktif',
            value: stats.active,
            icon: ListTodo,
            color: '#3f50ee',
        },
        {
            label: 'Menunggu persetujuan',
            value: stats.waiting,
            icon: Clock3,
            color: '#d49b22',
        },
        {
            label: 'Selesai hari ini',
            value: stats.completedToday,
            icon: CheckCheck,
            color: '#5fa32f',
        },
        {
            label: 'Perlu perhatian',
            value: stats.attention,
            icon: AlertCircle,
            color: '#db6278',
        },
    ];
    const counts = [
        stats.active,
        stats.waiting,
        stats.completed,
        stats.attention,
    ];
    const total = counts.reduce((a, b) => a + b, 0);
    const gradient = counts
        .map(
            (count, i) =>
                `${cards[i].color} ${(counts.slice(0, i).reduce((a, b) => a + b, 0) / Math.max(total, 1)) * 100}% ${(counts.slice(0, i + 1).reduce((a, b) => a + b, 0) / Math.max(total, 1)) * 100}%`,
        )
        .join(',');
    return (
        <div className="space-y-6">
            <Head title="Dashboard" />
            <PageTitle
                title={`Selamat datang, ${auth.user.name.split(' ')[0]}`}
                description="Pantau pekerjaan dan aktivitas perusahaan dalam satu tempat."
            />
            <div className="flex flex-wrap justify-between gap-2 rounded-xl border border-border bg-surface p-3 text-xs">
                <span>Cakupan: {auth.scope}</span>
                <span>
                    {hasDemo
                        ? 'Data demo · Untuk validasi MVP'
                        : 'Data pada cakupan akses Anda'}{' '}
                    ·{' '}
                    {new Date().toLocaleDateString('id-ID', {
                        timeZone: 'Asia/Jakarta',
                    })}
                </span>
            </div>
            <div className="grid grid-cols-2 gap-4 xl:grid-cols-4">
                {cards.map((card) => (
                    <div key={card.label} className="panel p-5">
                        <card.icon size={22} style={{ color: card.color }} />
                        <p className="mt-4 text-xs text-muted-foreground">
                            {card.label}
                        </p>
                        <p className="mt-2 text-3xl font-bold">{card.value}</p>
                    </div>
                ))}
            </div>
            <div className="grid gap-5 xl:grid-cols-[1.7fr_1fr]">
                <section className="panel p-6">
                    <h2 className="section-title">Ringkasan pekerjaan</h2>
                    <div className="flex flex-wrap items-center justify-center gap-8 py-6">
                        <div
                            role="img"
                            aria-label={`${total} pekerjaan, ${stats.completed} selesai`}
                            className="flex size-44 items-center justify-center rounded-full"
                            style={{
                                background: total
                                    ? `conic-gradient(${gradient})`
                                    : '#e4e8f4',
                            }}
                        >
                            <div className="flex size-32 flex-col items-center justify-center rounded-full bg-surface">
                                <b className="text-3xl">{total}</b>
                                <span className="text-xs">Total pekerjaan</span>
                            </div>
                        </div>
                        <div className="space-y-3">
                            {cards.map((card, i) => (
                                <p
                                    key={card.label}
                                    className="flex items-center gap-3 text-xs"
                                >
                                    <span
                                        className="size-2 rounded"
                                        style={{ background: card.color }}
                                    />
                                    {i === 2 ? 'Selesai (semua)' : card.label}
                                    <b>{counts[i]}</b>
                                </p>
                            ))}
                        </div>
                    </div>
                </section>
                <section className="brand-hero rounded-2xl p-6 text-white">
                    <Sparkles className="text-[#a7f279]" />
                    <h2 className="mt-5 text-2xl font-semibold">
                        Satu pusat kendali.
                        <br />
                        Lebih banyak potensi.
                    </h2>
                    <p className="mt-3 text-sm text-blue-100">
                        Siapkan asisten AI untuk mendukung setiap departemen.
                    </p>
                    <Link
                        href="/ai"
                        className="mt-6 inline-block rounded-lg bg-[#a7f279] px-4 py-2 text-sm font-semibold text-slate-900"
                    >
                        Buka AI Manager →
                    </Link>
                    <p className="mt-3 text-xs text-blue-100">
                        Integrasi AI belum dikonfigurasi
                    </p>
                </section>
            </div>
            <section>
                <h2 className="section-title mb-4">Status AI Departemen</h2>
                <Agents departments={departments} />
            </section>
            <section className="panel p-5">
                <h2 className="section-title mb-4">Daftar pekerjaan</h2>
                <form
                    className="mb-4 flex flex-wrap gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            '/dashboard',
                            { search, status },
                            { preserveState: true, preserveScroll: true },
                        );
                    }}
                >
                    <input
                        aria-label="Cari pekerjaan"
                        className="field min-w-0 flex-1"
                        placeholder="Cari pekerjaan atau referensi…"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <select
                        aria-label="Filter status"
                        className="field w-auto"
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                    >
                        <option value="">Semua status</option>
                        {Object.entries(labels).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <button className="rounded-lg bg-primary px-4 py-2 text-primary-foreground">
                        Terapkan
                    </button>
                </form>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr className="border-b border-border">
                                {[
                                    'Pekerjaan',
                                    'Departemen',
                                    'Penanggung jawab',
                                    'Status',
                                    'Tenggat',
                                ].map((x) => (
                                    <th key={x} className="p-3">
                                        {x}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {items.data.map((item) => (
                                <tr
                                    key={item.id}
                                    className="border-b border-border"
                                >
                                    <td className="p-3">
                                        <b>{item.title}</b>
                                        <p className="text-xs text-muted-foreground">
                                            {item.reference}
                                            {item.is_demo ? ' · Demo' : ''}
                                        </p>
                                    </td>
                                    <td className="p-3">{item.department}</td>
                                    <td className="p-3">{item.assignee}</td>
                                    <td className="p-3">
                                        {labels[item.status] ?? item.status}
                                    </td>
                                    <td className="p-3 whitespace-nowrap">
                                        {new Date(
                                            item.due_at.replace(' ', 'T') + 'Z',
                                        ).toLocaleDateString('id-ID', {
                                            timeZone: 'Asia/Jakarta',
                                        })}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!items.data.length && (
                    <p className="py-8 text-center text-muted-foreground">
                        Belum ada pekerjaan yang sesuai. Modul transaksi belum
                        terintegrasi.
                    </p>
                )}
                <Pagination page={items} />
            </section>
        </div>
    );
}

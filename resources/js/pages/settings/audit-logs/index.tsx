import { Head, router } from '@inertiajs/react';
import { Eye } from 'lucide-react';
import { TableRowAction } from '@/components/table-row-action';
import { useState } from 'react';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
import { ClipboardList, MonitorSmartphone } from 'lucide-react';

export type Audit = {
    id: number;
    actor: { name: string; email: string } | null;
    action: string;
    subject: { type: string; id: number; label: string };
    created_at: string;
    old_values: Record<string, unknown>;
    new_values: Record<string, unknown>;
    ip_address: string | null;
};

type SessionRow = {
    user: string;
    device: string;
    ip_address: string | null;
    last_activity: number;
    status: 'Berlaku' | 'Kedaluwarsa';
};

type SessionPage = {
    data: SessionRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

const tabs = [
    { id: 'sessions', label: 'Sesi & Perangkat', icon: MonitorSmartphone },
    { id: 'activity', label: 'Audit Aktivitas', icon: ClipboardList },
] as const;

export default function AuditLogs({
    logs,
    filters,
    actions,
    sessions,
    session_available,
    active_tab,
}: {
    logs: Paginated<Audit>;
    filters: { search: string; action: string | null };
    actions: string[];
    sessions: SessionPage;
    session_available: boolean;
    active_tab: 'sessions' | 'activity';
}) {
    const [search, setSearch] = useState(filters.search);
    const [action, setAction] = useState(filters.action ?? '');

    return (
        <>
            <Head title="Keamanan & Audit" />
            <PageTitle
                title="Keamanan & Audit"
                description="Pantau sesi pengguna dan tinjau riwayat aktivitas keamanan."
            />
            <nav
                className="mb-6 flex w-fit max-w-full rounded-lg border border-border bg-card p-1"
                aria-label="Navigasi keamanan dan audit"
                role="tablist"
            >
                {tabs.map((item) => {
                    const Icon = item.icon;

                    return (
                        <button
                            key={item.id}
                            type="button"
                            role="tab"
                            aria-selected={active_tab === item.id}
                            className={`inline-flex items-center gap-2 rounded-md px-5 py-2 text-sm font-medium ring-1 ring-inset focus-visible:outline-2 focus-visible:outline-ring ${active_tab === item.id ? 'bg-primary/10 text-primary ring-primary/20' : 'text-muted-foreground ring-transparent hover:bg-muted hover:text-foreground'}`}
                            onClick={() =>
                                router.get(
                                    '/settings/audit-logs',
                                    { tab: item.id },
                                    {
                                        preserveScroll: true,
                                        preserveState: true,
                                    },
                                )
                            }
                        >
                            <Icon className="size-4" /> {item.label}
                        </button>
                    );
                })}
            </nav>
            <section className="panel min-w-0 p-4 sm:p-5">
                {active_tab === 'sessions' && (
                    <div role="tabpanel" className="min-w-0">
                        {!session_available ? (
                            <p className="rounded-lg border border-divider p-4 text-sm text-muted">
                                Data sesi tidak tersedia karena penyimpanan sesi
                                saat ini tidak menggunakan tabel database.
                            </p>
                        ) : (
                            <>
                                <div className="min-w-0 overflow-x-auto">
                                    <table className="w-full min-w-[720px] text-left text-sm">
                                        <thead>
                                            <tr>
                                                {[
                                                    'Pengguna',
                                                    'Perangkat',
                                                    'Alamat IP',
                                                    'Aktivitas Terakhir',
                                                    'Status',
                                                ].map((label) => (
                                                    <th
                                                        className="p-3"
                                                        key={label}
                                                    >
                                                        {label}
                                                    </th>
                                                ))}
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {sessions.data.map(
                                                (session, index) => (
                                                    <tr
                                                        key={`${session.user}-${session.last_activity}-${index}`}
                                                        className="border-t border-divider"
                                                    >
                                                        <td className="p-3">
                                                            {session.user}
                                                        </td>
                                                        <td className="p-3">
                                                            {session.device}
                                                        </td>
                                                        <td className="p-3">
                                                            {session.ip_address ||
                                                                '—'}
                                                        </td>
                                                        <td className="p-3">
                                                            {new Date(
                                                                session.last_activity *
                                                                    1000,
                                                            ).toLocaleString(
                                                                'id-ID',
                                                                {
                                                                    timeZone:
                                                                        'Asia/Jakarta',
                                                                },
                                                            )}
                                                        </td>
                                                        <td className="p-3">
                                                            <span className="rounded-full bg-muted/10 px-2.5 py-1">
                                                                {session.status}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                                {!sessions.data.length && (
                                    <p className="py-6 text-center text-sm text-muted">
                                        Belum ada data sesi.
                                    </p>
                                )}
                                {sessions.last_page > 1 && (
                                    <div className="mt-4 flex items-center justify-end gap-2 text-sm">
                                        <button
                                            className="button-secondary rounded px-3 py-2 disabled:opacity-50"
                                            disabled={
                                                sessions.current_page <= 1
                                            }
                                            onClick={() =>
                                                router.get(
                                                    '/settings/audit-logs',
                                                    {
                                                        tab: 'sessions',
                                                        sessions_page:
                                                            sessions.current_page -
                                                            1,
                                                    },
                                                    { preserveState: true },
                                                )
                                            }
                                        >
                                            Sebelumnya
                                        </button>
                                        <span>
                                            {sessions.current_page} /{' '}
                                            {sessions.last_page}
                                        </span>
                                        <button
                                            className="button-secondary rounded px-3 py-2 disabled:opacity-50"
                                            disabled={
                                                sessions.current_page >=
                                                sessions.last_page
                                            }
                                            onClick={() =>
                                                router.get(
                                                    '/settings/audit-logs',
                                                    {
                                                        tab: 'sessions',
                                                        sessions_page:
                                                            sessions.current_page +
                                                            1,
                                                    },
                                                    { preserveState: true },
                                                )
                                            }
                                        >
                                            Berikutnya
                                        </button>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                )}

                {active_tab === 'activity' && (
                    <div role="tabpanel" className="min-w-0">
                        <form
                            className="mb-4 flex flex-wrap gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get(
                                    '/settings/audit-logs',
                                    { search, action, tab: active_tab },
                                    { preserveState: true },
                                );
                            }}
                        >
                            <input
                                aria-label="Cari pelaku"
                                className="field min-w-0 flex-1"
                                placeholder="Cari nama atau email pelaku"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                            <select
                                aria-label="Jenis aktivitas"
                                className="field w-auto"
                                value={action}
                                onChange={(e) => setAction(e.target.value)}
                            >
                                <option value="">Semua aktivitas</option>
                                {actions.map((item) => (
                                    <option key={item}>{item}</option>
                                ))}
                            </select>
                            <button className="button-primary rounded px-4 py-2">
                                Terapkan
                            </button>
                        </form>
                        <div className="min-w-0 overflow-x-auto">
                            <table className="w-full min-w-[640px] text-left text-sm">
                                <thead>
                                    <tr>
                                        {[
                                            'Waktu',
                                            'Pelaku',
                                            'Aktivitas',
                                            'Target',
                                            'Aksi',
                                        ].map((label) => (
                                            <th className="p-3" key={label}>
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {logs.data.map((log) => (
                                        <tr
                                            key={log.id}
                                            className="border-t border-divider"
                                        >
                                            <td className="p-3">
                                                {new Date(
                                                    log.created_at,
                                                ).toLocaleString('id-ID', {
                                                    timeZone: 'Asia/Jakarta',
                                                })}
                                            </td>
                                            <td className="p-3">
                                                {log.actor?.name ??
                                                    (log.action ===
                                                    'authentication.failed'
                                                        ? 'Percobaan login'
                                                        : 'Sistem')}
                                            </td>
                                            <td className="p-3">
                                                {log.action}
                                            </td>
                                            <td className="p-3">
                                                {log.subject.label}
                                            </td>
                                            <td className="p-3">
                                                <div className="flex justify-end">
                                                    <TableRowAction
                                                        href={`/settings/audit-logs/${log.id}`}
                                                        label="Lihat detail audit"
                                                        icon={Eye}
                                                    />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        {!logs.data.length && (
                            <p className="py-6 text-center text-sm text-muted">
                                Belum ada aktivitas yang sesuai.
                            </p>
                        )}
                        <Pagination page={logs} />
                    </div>
                )}
            </section>
        </>
    );
}

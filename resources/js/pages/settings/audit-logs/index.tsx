import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
export type Audit = {
    id: number;
    actor: { name: string; email: string } | null;
    action: string;
    created_at: string;
    old_values: Record<string, unknown>;
    new_values: Record<string, unknown>;
    ip_address: string | null;
};
export default function AuditLogs({
    logs,
    filters,
    actions,
}: {
    logs: Paginated<Audit>;
    filters: { search: string; action: string | null };
    actions: string[];
}) {
    const [search, setSearch] = useState(filters.search);
    const [action, setAction] = useState(filters.action ?? '');
    return (
        <>
            <Head title="Audit Log" />
            <PageTitle
                title="Audit Log"
                description="Jejak perubahan administratif. Catatan hanya dapat dibaca."
            />
            <section className="panel min-w-0 p-4 sm:p-5">
                <form
                    className="mb-4 flex flex-wrap gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            '/settings/audit-logs',
                            { search, action },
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
                        {actions.map((a) => (
                            <option key={a}>{a}</option>
                        ))}
                    </select>
                    <button className="rounded bg-primary px-4 py-2 text-primary-foreground">
                        Terapkan
                    </button>
                </form>
                <div className="min-w-0 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                {['Waktu', 'Pelaku', 'Aktivitas', 'Detail'].map(
                                    (x) => (
                                        <th className="p-3" key={x}>
                                            {x}
                                        </th>
                                    ),
                                )}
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
                                        {log.actor?.name ?? 'Sistem'}
                                    </td>
                                    <td className="p-3">{log.action}</td>
                                    <td className="p-3">
                                        <Link
                                            className="text-primary"
                                            href={`/settings/audit-logs/${log.id}`}
                                            prefetch="hover"
                                        >
                                            Lihat
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!logs.data.length && (
                    <p className="py-6 text-center">
                        Belum ada aktivitas yang sesuai.
                    </p>
                )}
                <Pagination page={logs} />
            </section>
        </>
    );
}

import { Head, Link } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import type { Audit } from './index';
export default function AuditShow({ log }: { log: Audit }) {
    return (
        <>
            <Head title="Detail Audit" />
            <Link
                href="/settings/audit-logs"
                className="mb-4 inline-block text-primary"
            >
                ← Audit log
            </Link>
            <PageTitle
                title={log.action}
                description={`${log.actor?.name ?? 'Sistem'} · ${new Date(log.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })}`}
            />
            <div className="grid gap-6 md:grid-cols-2">
                {(
                    [
                        ['Sebelum', log.old_values],
                        ['Sesudah', log.new_values],
                    ] as const
                ).map(([title, values]) => (
                    <section className="panel min-w-0 p-6" key={title}>
                        <h2 className="font-semibold">{title}</h2>
                        <pre className="mt-4 overflow-auto text-sm break-all whitespace-pre-wrap">
                            {JSON.stringify(values, null, 2)}
                        </pre>
                    </section>
                ))}
            </div>
        </>
    );
}

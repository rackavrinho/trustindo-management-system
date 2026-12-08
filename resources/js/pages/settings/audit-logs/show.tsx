import { Head } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import type { Audit } from './index';
type AuditDetail = Audit & {
    subject: { type: string; id: number };
    user_agent: string | null;
};

export default function AuditShow({ log }: { log: AuditDetail }) {
    const module = log.action.split('.')[0].replaceAll('_', ' ');
    const outcome =
        [log.new_values.result, log.new_values.status].find(
            (value): value is string => typeof value === 'string',
        ) ?? 'Tercatat';

    return (
        <>
            <Head title="Detail Audit" />
            <PageTitle
                title={log.action}
                description={`${log.actor?.name ?? 'Sistem'} · ${new Date(log.created_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta' })}`}
            />
            <section className="panel mb-6 grid gap-4 p-4 text-sm sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <p className="text-muted-foreground">Pengguna</p>
                    <p className="mt-1 font-medium">
                        {log.actor?.name ?? 'Tidak diketahui'}
                    </p>
                </div>
                <div>
                    <p className="text-muted-foreground">Modul</p>
                    <p className="mt-1 font-medium capitalize">{module}</p>
                </div>
                <div>
                    <p className="text-muted-foreground">Referensi</p>
                    <p className="mt-1 font-medium">
                        {log.subject.type.split('\\').pop()} #{log.subject.id}
                    </p>
                </div>
                <div>
                    <p className="text-muted-foreground">Waktu</p>
                    <p className="mt-1 font-medium">
                        {new Date(log.created_at).toLocaleString('id-ID', {
                            timeZone: 'Asia/Jakarta',
                        })}
                    </p>
                </div>
                <div>
                    <p className="text-muted-foreground">Hasil</p>
                    <p className="mt-1 font-medium">{outcome}</p>
                </div>
                {log.ip_address && (
                    <div>
                        <p className="text-muted-foreground">Alamat IP</p>
                        <p className="mt-1 font-medium">{log.ip_address}</p>
                    </div>
                )}
            </section>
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

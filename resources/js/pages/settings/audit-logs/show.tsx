import { Head } from '@inertiajs/react';
import { PageTitle } from '@/components/workspace';
import type { Audit } from './index';
type AuditDetail = Audit & {
    user_agent: string | null;
};

const fieldLabels: Record<string, string> = {
    name: 'Nama',
    email: 'Email',
    position_id: 'Jabatan',
    department_id: 'Departemen',
    position_title: 'Jabatan',
    role_ids: 'Role',
    module_access_configured: 'Pengaturan Module Access',
    module_access: 'Module Access',
    department_access: 'Department Scope',
    is_active: 'Status aktif',
    customer_code: 'Kode Customer',
    responsible_user_id: 'Penanggung jawab',
    description: 'Deskripsi',
    notes: 'Catatan',
    result: 'Hasil',
    sessions_invalidated: 'Sesi dibatalkan',
    password_reset_tokens_invalidated: 'Token reset password dibatalkan',
    initial_password_change_required: 'Wajib mengganti password awal',
};

function formatValue(value: unknown): string {
    if (typeof value === 'string') return JSON.stringify(value);
    return JSON.stringify(value, null, 2) ?? 'undefined';
}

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
                        {log.subject.label} ({log.subject.type})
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
                        {Object.keys(values).length === 0 ? (
                            <p className="mt-4 text-sm text-muted-foreground">
                                Tidak ada perubahan tercatat.
                            </p>
                        ) : (
                            <dl className="mt-4 space-y-4">
                                {Object.entries(values).map(([key, value]) => (
                                    <div className="min-w-0" key={key}>
                                        <dt className="text-sm font-medium text-muted-foreground">
                                            {fieldLabels[key] ?? key}
                                        </dt>
                                        <dd className="mt-1 overflow-auto rounded bg-muted/30 p-2 font-mono text-sm break-all whitespace-pre-wrap">
                                            {formatValue(value)}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </section>
                ))}
            </div>
        </>
    );
}

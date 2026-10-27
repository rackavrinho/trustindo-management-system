import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import EmployeeForm from '@/components/employee-form';
import type { Employee, Options } from '@/components/employee-form';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
export default function Users({
    users,
    filters,
    canCreate,
    ...options
}: Options & {
    users: Paginated<Employee>;
    filters: { search: string };
    canCreate: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    return (
        <div className="space-y-6">
            <Head title="Manajemen Pengguna" />
            <PageTitle
                title="Manajemen Pengguna"
                description="Kelola akun karyawan, jabatan, dan hak akses."
            />
            {canCreate && <EmployeeForm {...options} />}
            <section className="panel p-5">
                <form
                    className="mb-4 flex gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(
                            '/settings/users',
                            { search },
                            { preserveState: true },
                        );
                    }}
                >
                    <input
                        aria-label="Cari pengguna"
                        className="field"
                        value={search}
                        placeholder="Cari nama atau email"
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <button className="rounded bg-primary px-4 text-primary-foreground">
                        Cari
                    </button>
                </form>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead>
                            <tr>
                                {[
                                    'Nama',
                                    'Departemen / Jabatan',
                                    'Role',
                                    'Status',
                                ].map((x) => (
                                    <th className="p-3" key={x}>
                                        {x}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.map((u) => (
                                <tr
                                    className="border-t border-border"
                                    key={u.id}
                                >
                                    <td className="p-3">
                                        <Link
                                            className="font-semibold text-primary"
                                            href={`/settings/users/${u.id}`}
                                        >
                                            {u.name}
                                        </Link>
                                        <p>{u.email}</p>
                                    </td>
                                    <td className="p-3">
                                        {u.department ?? '—'}
                                        <p>{u.position ?? '—'}</p>
                                    </td>
                                    <td className="p-3">
                                        {u.roles.map((r) => r.name).join(', ')}
                                    </td>
                                    <td className="p-3">
                                        {u.is_active ? 'Aktif' : 'Nonaktif'}
                                        <p className="text-xs">
                                            {u.is_email_verified
                                                ? 'Email terverifikasi'
                                                : 'Email belum terverifikasi'}
                                        </p>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!users.data.length && (
                    <p className="py-6 text-center">
                        Tidak ada pengguna yang sesuai.
                    </p>
                )}
                <Pagination page={users} />
            </section>
        </div>
    );
}

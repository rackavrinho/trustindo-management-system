import { Head, Link, router } from '@inertiajs/react';
import {
    Eye,
    Filter,
    Pencil,
    Plus,
    Power,
    RotateCcw,
    Search,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { Employee, Options } from '@/components/employee-form';
import { EmployeeCreateDialog } from '@/components/employee-create-dialog';
import { Button } from '@/components/ui/button';
import { PageTitle, Pagination } from '@/components/workspace';
import type { Paginated } from '@/components/workspace';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

type Department = { id: number; name: string };
type RoleOption = { id: number; name: string };
type Filters = {
    search: string;
    department: string;
    role: string;
    status: string;
};

type AccessSummary = {
    configured: boolean;
    role_permission_modules: string[];
    configured_modules: string[];
    effective_modules: string[];
};

function UserAccessSummary({ access }: { access: AccessSummary }) {
    const list = (modules: string[]) =>
        modules.length ? modules.join(', ') : 'Tidak ada';

    return (
        <div className="max-w-64 space-y-1 text-xs">
            {!access.configured ? (
                <>
                    <p className="font-semibold text-foreground">
                        Mengikuti Role
                    </p>
                    <p className="text-muted-foreground">
                        Role memberi permission pada:{' '}
                        {list(access.role_permission_modules)}
                    </p>
                </>
            ) : (
                <>
                    <p className="font-semibold text-foreground">
                        Efektif: {list(access.effective_modules)}
                    </p>
                    <p className="text-muted-foreground">
                        Permission Role: {list(access.role_permission_modules)}
                    </p>
                    <p className="text-muted-foreground">
                        Pembatas modul: {list(access.configured_modules)}
                    </p>
                </>
            )}
            <p className="text-muted-foreground">
                Data tetap mengikuti Policy, departemen, dan ownership.
            </p>
        </div>
    );
}

export default function Users({
    users,
    filters,
    departments,
    filterRoles,
    canCreate,
    createOptions,
}: {
    users: Paginated<Employee>;
    filters: Filters;
    departments: Department[];
    filterRoles: RoleOption[];
    canCreate: boolean;
    createOptions: Options | null;
}) {
    const [search, setSearch] = useState(filters.search);
    const [department, setDepartment] = useState(filters.department);
    const [role, setRole] = useState(filters.role);
    const [status, setStatus] = useState(filters.status);
    const [filterOpen, setFilterOpen] = useState(false);
    const [createOpen, setCreateOpen] = useState(false);
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/settings/users',
            { search, department, role, status },
            { preserveState: true, preserveScroll: true },
        );
        setFilterOpen(false);
    };

    const resetFilters = () => {
        setSearch('');
        setDepartment('');
        setRole('');
        setStatus('');
        router.get(
            '/settings/users',
            {},
            { preserveState: true, preserveScroll: true },
        );
        setFilterOpen(false);
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Pengguna & Hak Akses" />
            <PageTitle
                title="Pengguna & Hak Akses"
                description="Kelola akun karyawan, jabatan, dan hak akses."
            />
            {canCreate && createOptions && (
                <EmployeeCreateDialog
                    {...createOptions}
                    open={createOpen}
                    onOpenChange={setCreateOpen}
                />
            )}
            <section className="panel min-w-0 overflow-hidden">
                <div className="flex flex-wrap justify-end gap-2 border-b border-divider p-4">
                    <Sheet open={filterOpen} onOpenChange={setFilterOpen}>
                        <SheetTrigger asChild>
                            <Button type="button" variant="outline">
                                <Filter
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Filter
                            </Button>
                        </SheetTrigger>
                        <SheetContent className="w-full gap-0 p-0 sm:max-w-md">
                            <form
                                onSubmit={applyFilters}
                                className="flex min-h-0 flex-1 flex-col"
                            >
                                <SheetHeader className="border-b border-divider text-left">
                                    <SheetTitle>Filter pengguna</SheetTitle>
                                    <SheetDescription>
                                        Cari berdasarkan nama, email, jabatan,
                                        hak akses, departemen, role, atau
                                        status.
                                    </SheetDescription>
                                </SheetHeader>
                                <div className="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                                    <section className="rounded-xl border border-divider p-4">
                                        <h2 className="font-medium">
                                            Filter dasar
                                        </h2>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Cari nama dan informasi akun
                                            pengguna.
                                        </p>
                                        <label className="mt-4 block">
                                            <span className="label">
                                                Pencarian
                                            </span>
                                            <span className="relative block">
                                                <Search
                                                    aria-hidden="true"
                                                    className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                                />
                                                <input
                                                    aria-label="Cari pengguna"
                                                    data-has-search-icon="true"
                                                    className="field w-full"
                                                    style={{
                                                        paddingLeft: '2.5rem',
                                                    }}
                                                    value={search}
                                                    placeholder="Cari pengguna..."
                                                    onChange={(event) =>
                                                        setSearch(
                                                            event.target.value,
                                                        )
                                                    }
                                                />
                                            </span>
                                        </label>
                                    </section>
                                    <section className="rounded-xl border border-divider p-4">
                                        <h2 className="font-medium">
                                            Filter lanjutan
                                        </h2>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            Batasi hasil berdasarkan departemen,
                                            role, dan status.
                                        </p>
                                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                                            <label>
                                                <span className="label">
                                                    Departemen
                                                </span>
                                                <select
                                                    aria-label="Filter departemen"
                                                    className="field"
                                                    value={department}
                                                    onChange={(event) =>
                                                        setDepartment(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Semua departemen
                                                    </option>
                                                    {departments.map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label>
                                                <span className="label">
                                                    Role
                                                </span>
                                                <select
                                                    aria-label="Filter role"
                                                    className="field"
                                                    value={role}
                                                    onChange={(event) =>
                                                        setRole(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Semua role
                                                    </option>
                                                    {filterRoles.map((item) => (
                                                        <option
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.name}
                                                        </option>
                                                    ))}
                                                </select>
                                            </label>
                                            <label>
                                                <span className="label">
                                                    Status
                                                </span>
                                                <select
                                                    aria-label="Filter status"
                                                    className="field"
                                                    value={status}
                                                    onChange={(event) =>
                                                        setStatus(
                                                            event.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        Semua status
                                                    </option>
                                                    <option value="active">
                                                        Aktif
                                                    </option>
                                                    <option value="inactive">
                                                        Nonaktif
                                                    </option>
                                                </select>
                                            </label>
                                        </div>
                                    </section>
                                </div>
                                <SheetFooter className="border-t border-divider sm:flex-col">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={resetFilters}
                                    >
                                        <RotateCcw
                                            aria-hidden="true"
                                            className="mr-2 size-4"
                                        />
                                        Reset
                                    </Button>
                                    <Button type="submit">
                                        <Search
                                            aria-hidden="true"
                                            className="mr-2 size-4"
                                        />
                                        Terapkan Filter
                                    </Button>
                                </SheetFooter>
                            </form>
                        </SheetContent>
                    </Sheet>
                    {canCreate && createOptions && (
                        <Button
                            type="button"
                            onClick={() => setCreateOpen(true)}
                        >
                            <Plus aria-hidden="true" className="mr-2 size-4" />
                            Tambah Pengguna
                        </Button>
                    )}
                </div>
                <div className="min-w-0 overflow-x-auto">
                    <table className="w-full min-w-[1050px] text-left text-sm">
                        <thead className="bg-muted/40 text-muted-foreground">
                            <tr>
                                {[
                                    'Nama Pengguna',
                                    'Email / Login',
                                    'Departemen',
                                    'Jabatan',
                                    'Role',
                                    'Hak Akses',
                                    'Status',
                                    'Login Terakhir',
                                    'Aksi',
                                ].map((label) => (
                                    <th
                                        className="px-4 py-3 font-medium whitespace-nowrap"
                                        key={label}
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.map((user) => (
                                <tr
                                    className="border-t border-divider"
                                    key={user.id}
                                >
                                    <td className="px-4 py-3">
                                        <Link
                                            className="font-semibold text-primary hover:underline"
                                            href={`/settings/users/${user.id}`}
                                        >
                                            {user.name}
                                        </Link>
                                        <p className="text-xs text-muted-foreground">
                                            USR-
                                            {String(user.id).padStart(4, '0')}
                                        </p>
                                    </td>
                                    <td className="px-4 py-3">{user.email}</td>
                                    <td className="px-4 py-3">
                                        {user.department ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.position ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.roles
                                            .map((item) => item.name)
                                            .join(', ') || '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.access ? (
                                            <UserAccessSummary
                                                access={user.access}
                                            />
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <span
                                            className={
                                                user.is_active
                                                    ? 'rounded-full bg-emerald-50 px-2 py-1 text-xs font-medium text-emerald-700'
                                                    : 'rounded-full bg-muted px-2 py-1 text-xs font-medium text-muted-foreground'
                                            }
                                        >
                                            {user.is_active
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3 text-muted-foreground">
                                        {user.last_active_at ??
                                            'Belum tersedia'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-1">
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Lihat ${user.name}`}
                                            >
                                                <Link
                                                    href={`/settings/users/${user.id}`}
                                                >
                                                    <Eye className="size-4" />
                                                </Link>
                                            </Button>
                                            {user.can_update && (
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Ubah ${user.name}`}
                                                >
                                                    <Link
                                                        href={`/settings/users/${user.id}`}
                                                    >
                                                        <Pencil className="size-4" />
                                                    </Link>
                                                </Button>
                                            )}
                                            {user.can_deactivate && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`${user.is_active ? 'Nonaktifkan' : 'Aktifkan'} ${user.name}`}
                                                    onClick={() => {
                                                        const verb =
                                                            user.is_active
                                                                ? 'deactivate'
                                                                : 'reactivate';
                                                        const prompt =
                                                            user.is_active
                                                                ? `Nonaktifkan akun ${user.name}? Sesi aktifnya akan dicabut.`
                                                                : `Aktifkan kembali akun ${user.name}?`;
                                                        if (
                                                            window.confirm(
                                                                prompt,
                                                            )
                                                        )
                                                            router.patch(
                                                                `/settings/users/${user.id}/${verb}`,
                                                            );
                                                    }}
                                                >
                                                    <Power className="size-4" />
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!users.data.length && (
                    <p className="py-8 text-center text-sm text-muted-foreground">
                        Tidak ada pengguna yang sesuai.
                    </p>
                )}
                <div className="px-4 pb-4">
                    <Pagination page={users} />
                </div>
            </section>
        </div>
    );
}

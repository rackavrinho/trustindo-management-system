import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Eye,
    Filter,
    KeyRound,
    Pencil,
    Plus,
    Power,
    RotateCcw,
    Search,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import type { Employee } from '@/components/employee-form';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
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
    view: string;
};

export default function Users({
    users,
    filters,
    departments,
    filterRoles,
    canCreate,
    canResetPassword,
}: {
    users: Paginated<Employee>;
    filters: Filters;
    departments: Department[];
    filterRoles: RoleOption[];
    canCreate: boolean;
    canResetPassword: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    const [department, setDepartment] = useState(filters.department);
    const [role, setRole] = useState(filters.role);
    const [status, setStatus] = useState(filters.status);
    const [filterOpen, setFilterOpen] = useState(false);
    const [resetTarget, setResetTarget] = useState<Employee | null>(null);
    const [resetError, setResetError] = useState('');
    const [accountTarget, setAccountTarget] = useState<Employee | null>(null);
    const [accountAction, setAccountAction] = useState<'delete' | 'restore'>(
        'delete',
    );
    const [accountError, setAccountError] = useState('');
    const page = usePage<{ flash?: { status?: string } }>();
    const resetForm = useForm({
        password: '',
        password_confirmation: '',
        current_password: '',
    });
    const accountForm = useForm({ current_password: '' });
    const closeAccountDialog = (open: boolean) => {
        if (open || accountForm.processing) return;
        setAccountTarget(null);
        accountForm.reset();
        accountForm.clearErrors();
        setAccountError('');
    };
    const submitAccountAction = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!accountTarget) return;
        setAccountError('');
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                accountForm.reset();
                accountForm.clearErrors();
                setAccountTarget(null);
            },
            onError: () =>
                setAccountError(
                    'Tindakan gagal. Pastikan password Super Admin benar dan akun masih memenuhi syarat.',
                ),
        };
        if (accountAction === 'delete') {
            accountForm.delete(`/settings/users/${accountTarget.id}`, options);
        } else {
            accountForm.post(
                `/settings/users/${accountTarget.id}/restore`,
                options,
            );
        }
    };
    const closeResetDialog = (open: boolean) => {
        if (open || resetForm.processing) return;
        setResetTarget(null);
        resetForm.reset();
        resetForm.clearErrors();
        setResetError('');
    };
    const submitReset = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (!resetTarget) return;
        setResetError('');
        resetForm.post(`/settings/users/${resetTarget.id}/password-reset`, {
            preserveScroll: true,
            onSuccess: () => {
                resetForm.reset();
                resetForm.clearErrors();
                setResetTarget(null);
            },
            onError: () =>
                setResetError(
                    'Reset password gagal. Periksa kembali password sementara dan password Super Admin.',
                ),
        });
    };
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        router.get(
            '/settings/users',
            { search, department, role, status, view: filters.view },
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
            { view: filters.view },
            { preserveState: true, preserveScroll: true },
        );
        setFilterOpen(false);
    };

    return (
        <div className="min-w-0 space-y-6">
            <Head title="Manajemen Pengguna" />
            <PageTitle
                title="Manajemen Pengguna"
                description="Kelola akun, Department, jabatan, role, dan status pengguna."
            />
            <section className="panel min-w-0 overflow-hidden">
                {page.props.flash?.status && (
                    <p
                        role="status"
                        className="border-b border-divider bg-muted/40 px-4 py-3 text-sm text-foreground"
                    >
                        {page.props.flash.status}
                    </p>
                )}
                <div className="flex flex-wrap justify-end gap-2 border-b border-divider p-4">
                    <div
                        className="mr-auto flex gap-2"
                        role="tablist"
                        aria-label="Status akun"
                    >
                        {(
                            [
                                ['active', 'Daftar Pengguna'],
                                ['deleted', 'Terhapus'],
                            ] as const
                        ).map(([value, label]) => (
                            <Button
                                key={value}
                                type="button"
                                variant={
                                    filters.view === value
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() =>
                                    router.get(
                                        '/settings/users',
                                        {
                                            search,
                                            department,
                                            role,
                                            status,
                                            view: value,
                                        },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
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
                    {canCreate && (
                        <Button asChild>
                            <Link href="/settings/users/create">
                                <Plus
                                    aria-hidden="true"
                                    className="mr-2 size-4"
                                />
                                Tambah Pengguna
                            </Link>
                        </Button>
                    )}
                </div>
                <div className="min-w-0 overflow-x-auto">
                    <table className="w-full min-w-[640px] text-left text-sm">
                        <thead className="bg-muted/40 text-muted-foreground">
                            <tr>
                                {['Nama', 'Jabatan', 'Role', 'Aksi'].map(
                                    (label) => (
                                        <th
                                            className="px-4 py-3 font-medium whitespace-nowrap"
                                            key={label}
                                        >
                                            {label}
                                        </th>
                                    ),
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {users.data.map((user) => (
                                <tr
                                    className="border-t border-divider"
                                    key={user.id}
                                >
                                    <td className="px-4 py-3">
                                        {filters.view === 'active' ? (
                                            <Link
                                                className="font-semibold text-primary hover:underline"
                                                href={`/settings/users/${user.id}`}
                                            >
                                                {user.name}
                                            </Link>
                                        ) : (
                                            <span className="font-semibold">
                                                {user.name}
                                            </span>
                                        )}
                                        <p className="text-xs text-muted-foreground">
                                            {user.department ??
                                                'Belum memiliki Department'}{' '}
                                            ·{' '}
                                            {filters.view === 'deleted'
                                                ? 'Terhapus'
                                                : user.is_active
                                                  ? 'Aktif'
                                                  : 'Nonaktif'}
                                        </p>
                                        {user.restoration_review_required && (
                                            <div className="mt-1 space-y-1 text-xs text-amber-700">
                                                <p>
                                                    Perlu pemeriksaan akses
                                                    sebelum diaktifkan.
                                                </p>
                                                {user.restoration_access_issues?.map(
                                                    (issue) => (
                                                        <p key={issue}>
                                                            {issue}
                                                        </p>
                                                    ),
                                                )}
                                                {user.can_update && (
                                                    <Link
                                                        className="font-semibold underline"
                                                        href={`/settings/users/${user.id}#employee-access-form`}
                                                    >
                                                        Periksa konfigurasi
                                                        akses
                                                    </Link>
                                                )}
                                            </div>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.position ?? '—'}
                                    </td>
                                    <td className="px-4 py-3">
                                        {user.roles
                                            .map((item) => item.name)
                                            .join(', ') || '—'}
                                        {user.roles.some(
                                            (item) =>
                                                ![
                                                    'super_admin',
                                                    'admin',
                                                    'user',
                                                ].includes(item.slug),
                                        ) && (
                                            <span className="ml-2 rounded-full bg-muted px-2 py-0.5 text-[10px] text-muted-foreground">
                                                Kompatibilitas
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex items-center gap-1">
                                            {filters.view === 'active' && (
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
                                            )}
                                            {filters.view === 'active' &&
                                                user.can_update && (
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
                                            {filters.view === 'active' &&
                                                canResetPassword &&
                                                user.can_reset_password && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        title="Reset Password"
                                                        aria-label={`Reset Password untuk ${user.name}`}
                                                        onClick={() =>
                                                            setResetTarget(user)
                                                        }
                                                    >
                                                        <KeyRound className="size-4" />
                                                    </Button>
                                                )}
                                            {filters.view === 'active' &&
                                                ((user.is_active &&
                                                    user.can_deactivate) ||
                                                    (!user.is_active &&
                                                        user.can_reactivate)) && (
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
                                            {filters.view === 'active' &&
                                                user.can_delete_account && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Hapus akun ${user.name}`}
                                                        title="Hapus Akun"
                                                        onClick={() => {
                                                            setAccountAction(
                                                                'delete',
                                                            );
                                                            setAccountTarget(
                                                                user,
                                                            );
                                                        }}
                                                    >
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </Button>
                                                )}
                                            {filters.view === 'deleted' &&
                                                user.can_restore_account && (
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Pulihkan akun ${user.name}`}
                                                        title="Pulihkan Akun"
                                                        onClick={() => {
                                                            setAccountAction(
                                                                'restore',
                                                            );
                                                            setAccountTarget(
                                                                user,
                                                            );
                                                        }}
                                                    >
                                                        <RotateCcw className="size-4" />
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
            <Dialog open={resetTarget !== null} onOpenChange={closeResetDialog}>
                <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Reset Password</DialogTitle>
                        <DialogDescription>
                            {resetTarget && (
                                <span className="block text-foreground">
                                    {resetTarget.name} · {resetTarget.email} ·{' '}
                                    {resetTarget.roles
                                        .map((item) => item.name)
                                        .join(', ')}
                                </span>
                            )}
                            Seluruh sesi pengguna akan diakhiri. Pengguna wajib
                            mengganti password sementara setelah login kembali.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitReset} className="space-y-4">
                        {resetError && (
                            <p
                                role="alert"
                                className="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                            >
                                {resetError}
                            </p>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="temporary-password">
                                Password sementara
                            </Label>
                            <PasswordInput
                                id="temporary-password"
                                name="password"
                                autoComplete="new-password"
                                value={resetForm.data.password}
                                onChange={(event) =>
                                    resetForm.setData(
                                        'password',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    resetForm.errors.password,
                                )}
                            />
                            <InputError message={resetForm.errors.password} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="temporary-password-confirmation">
                                Konfirmasi password sementara
                            </Label>
                            <PasswordInput
                                id="temporary-password-confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                value={resetForm.data.password_confirmation}
                                onChange={(event) =>
                                    resetForm.setData(
                                        'password_confirmation',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    resetForm.errors.password_confirmation,
                                )}
                            />
                            <InputError
                                message={resetForm.errors.password_confirmation}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="actor-current-password">
                                Password Super Admin saat ini
                            </Label>
                            <PasswordInput
                                id="actor-current-password"
                                name="current_password"
                                autoComplete="current-password"
                                value={resetForm.data.current_password}
                                onChange={(event) =>
                                    resetForm.setData(
                                        'current_password',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    resetForm.errors.current_password,
                                )}
                            />
                            <InputError
                                message={resetForm.errors.current_password}
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={resetForm.processing}
                                onClick={() => closeResetDialog(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={resetForm.processing || !resetTarget}
                            >
                                {resetForm.processing
                                    ? 'Mereset…'
                                    : 'Reset Password'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <Dialog
                open={accountTarget !== null}
                onOpenChange={closeAccountDialog}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {accountAction === 'delete'
                                ? 'Hapus Akun'
                                : 'Pulihkan Akun'}
                        </DialogTitle>
                        <DialogDescription>
                            {accountTarget && (
                                <span className="mb-3 block text-foreground">
                                    {accountTarget.name} · {accountTarget.email}{' '}
                                    ·{' '}
                                    {accountTarget.roles
                                        .map((item) => item.name)
                                        .join(', ')}
                                </span>
                            )}
                            {accountAction === 'delete'
                                ? 'Akun pengguna akan dihapus dari daftar pengguna aktif. Pengguna tidak dapat login kembali, tetapi riwayat dokumen dan aktivitas tetap tersimpan.'
                                : 'Akun akan dipulihkan dengan role dan cakupan yang sama dalam keadaan nonaktif. Periksa akses sebelum mengaktifkannya kembali.'}
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitAccountAction} className="space-y-4">
                        {accountError && (
                            <p
                                role="alert"
                                className="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                            >
                                {accountError}
                            </p>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="account-current-password">
                                Password Super Admin saat ini
                            </Label>
                            <PasswordInput
                                id="account-current-password"
                                name="current_password"
                                autoComplete="current-password"
                                value={accountForm.data.current_password}
                                onChange={(event) =>
                                    accountForm.setData(
                                        'current_password',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={Boolean(
                                    accountForm.errors.current_password,
                                )}
                            />
                            <InputError
                                message={accountForm.errors.current_password}
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={accountForm.processing}
                                onClick={() => closeAccountDialog(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant={
                                    accountAction === 'delete'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={
                                    accountForm.processing || !accountTarget
                                }
                            >
                                {accountForm.processing
                                    ? 'Memproses…'
                                    : accountAction === 'delete'
                                      ? 'Hapus Akun'
                                      : 'Pulihkan Akun'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

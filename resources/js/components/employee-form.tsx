import { useForm } from '@inertiajs/react';
import { Eye, EyeOff } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/input-error';
import { Errors, Field } from '@/components/workspace';

export type Options = {
    emailVerificationEnabled: boolean;
    departments: {
        id: number;
        name: string;
        code?: string;
        module: string | null;
    }[];
    roles: {
        id: number | null;
        name: string;
        slug: string;
        available: boolean;
    }[];
    modules: {
        key: string;
        label: string;
        description: string;
        available: boolean;
    }[];
    passwordRules?: string;
};

export type Employee = {
    id: number;
    name: string;
    email: string;
    department: string | null;
    position: string | null;
    department_id: number | null;
    position_id: number | null;
    role_slug: string | null;
    has_legacy_role_assignment?: boolean;
    roles: { id: number; name: string; slug: string }[];
    is_active: boolean;
    is_email_verified: boolean;
    can_update?: boolean;
    can_reset_password?: boolean;
    can_deactivate?: boolean;
    can_reactivate?: boolean;
    restoration_review_required?: boolean;
    restoration_access_issues?: string[];
    module_access_configured: boolean;
    module_access: string[];
    department_access: number[];
};

type EmployeeFormData = {
    name: string;
    email: string;
    department_id: string;
    position: string;
    role_slug: string;
    password: string;
    password_confirmation: string;
    module_access: string[];
    department_access: string[];
    department_transfer_reviewed: boolean;
    department_module_omission_confirmed: boolean;
};

export default function EmployeeForm({
    departments,
    roles,
    modules,
    emailVerificationEnabled,
    passwordRules,
    employee,
}: Options & { employee?: Employee }) {
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmation, setShowConfirmation] = useState(false);
    const form = useForm<EmployeeFormData>({
        name: employee?.name ?? '',
        email: employee?.email ?? '',
        department_id: employee?.department_id
            ? String(employee.department_id)
            : '',
        position: employee?.position ?? '',
        role_slug: employee?.role_slug ?? '',
        password: '',
        password_confirmation: '',
        module_access: employee?.module_access ?? [],
        department_access: employee?.department_access.map(String) ?? [],
        department_transfer_reviewed: false,
        department_module_omission_confirmed: false,
    });
    const isSuperAdmin = form.data.role_slug === 'super_admin';
    const isAdmin = form.data.role_slug === 'admin';
    const isUser = form.data.role_slug === 'user';
    const departmentChanged = Boolean(
        employee &&
        form.data.department_id !== String(employee.department_id ?? ''),
    );
    const targetDepartment = departments.find(
        (department) => String(department.id) === form.data.department_id,
    );
    const targetModule = targetDepartment?.module ?? null;
    const targetModuleMissing = Boolean(
        departmentChanged &&
        (isAdmin || isUser) &&
        targetModule &&
        !form.data.module_access.includes(targetModule),
    );
    const originalModules = employee?.module_access ?? [];
    const addedModules = form.data.module_access.filter(
        (module) => !originalModules.includes(module),
    );
    const removedModules = originalModules.filter(
        (module) => !form.data.module_access.includes(module),
    );
    const retainedModules = originalModules.filter((module) =>
        form.data.module_access.includes(module),
    );

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        form.transform((data) => {
            const payload = { ...data };
            if (employee && !payload.role_slug)
                delete (payload as Partial<EmployeeFormData>).role_slug;
            if (payload.role_slug === 'super_admin')
                delete (payload as Partial<EmployeeFormData>).module_access;
            if (payload.role_slug !== 'admin')
                delete (payload as Partial<EmployeeFormData>).department_access;
            if (!departmentChanged) {
                delete (payload as Partial<EmployeeFormData>)
                    .department_transfer_reviewed;
                delete (payload as Partial<EmployeeFormData>)
                    .department_module_omission_confirmed;
            }
            if (
                employee &&
                !employee.module_access_configured &&
                !departmentChanged &&
                (!payload.role_slug ||
                    payload.role_slug === employee.role_slug) &&
                payload.module_access.length === 0
            ) {
                delete (payload as Partial<EmployeeFormData>).module_access;
            }
            if (employee) {
                delete (payload as Partial<EmployeeFormData>).password;
                delete (payload as Partial<EmployeeFormData>)
                    .password_confirmation;
            }
            return payload;
        });

        if (employee) {
            form.put(`/settings/users/${employee.id}`, {
                preserveScroll: true,
            });
        } else {
            form.post('/settings/users', {
                preserveScroll: true,
                onSuccess: () =>
                    form.reset('password', 'password_confirmation'),
            });
        }
    };

    return (
        <form
            id="employee-access-form"
            className="panel space-y-5 p-5"
            onSubmit={submit}
        >
            <div>
                <h2 className="section-title">
                    {employee ? 'Ubah pengguna' : 'Tambah pengguna'}
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Hak akses mengikuti role dan tetap dibatasi oleh module
                    scope, Department, ownership, dan policy.
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <Field label="Nama *">
                        <input
                            id="employee-name"
                            type="text"
                            autoComplete="name"
                            required
                            maxLength={255}
                            className="field w-full"
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                    </Field>
                    <InputError className="mt-1" message={form.errors.name} />
                </div>
                <div>
                    <Field label="Email *">
                        <input
                            id="employee-email"
                            type="email"
                            autoComplete="email"
                            required
                            maxLength={254}
                            className="field w-full"
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                    </Field>
                    <InputError className="mt-1" message={form.errors.email} />
                </div>
                {!employee && (
                    <>
                        <div>
                            <Field label="Password *">
                                <div className="flex gap-2">
                                    <input
                                        id="employee-password"
                                        type={
                                            showPassword ? 'text' : 'password'
                                        }
                                        autoComplete="new-password"
                                        required
                                        className="field min-w-0 flex-1"
                                        value={form.data.password}
                                        onChange={(event) =>
                                            form.setData(
                                                'password',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label={
                                            showPassword
                                                ? 'Sembunyikan password'
                                                : 'Tampilkan password'
                                        }
                                        onClick={() =>
                                            setShowPassword((shown) => !shown)
                                        }
                                    >
                                        {showPassword ? (
                                            <EyeOff className="size-4" />
                                        ) : (
                                            <Eye className="size-4" />
                                        )}
                                    </Button>
                                </div>
                            </Field>
                            {passwordRules && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {passwordRules}
                                </p>
                            )}
                            <InputError
                                className="mt-1"
                                message={form.errors.password}
                            />
                        </div>
                        <div>
                            <Field label="Konfirmasi Password *">
                                <div className="flex gap-2">
                                    <input
                                        id="employee-password-confirmation"
                                        type={
                                            showConfirmation
                                                ? 'text'
                                                : 'password'
                                        }
                                        autoComplete="new-password"
                                        required
                                        className="field min-w-0 flex-1"
                                        value={form.data.password_confirmation}
                                        onChange={(event) =>
                                            form.setData(
                                                'password_confirmation',
                                                event.target.value,
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="icon"
                                        aria-label={
                                            showConfirmation
                                                ? 'Sembunyikan konfirmasi password'
                                                : 'Tampilkan konfirmasi password'
                                        }
                                        onClick={() =>
                                            setShowConfirmation(
                                                (shown) => !shown,
                                            )
                                        }
                                    >
                                        {showConfirmation ? (
                                            <EyeOff className="size-4" />
                                        ) : (
                                            <Eye className="size-4" />
                                        )}
                                    </Button>
                                </div>
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.password_confirmation}
                            />
                        </div>
                    </>
                )}
                <div>
                    <Field
                        label={`Department utama${isAdmin || (isSuperAdmin && !form.data.position) ? ' (opsional)' : ' *'}`}
                    >
                        <select
                            id="employee-department"
                            className="field w-full"
                            required={isUser || Boolean(form.data.position)}
                            value={form.data.department_id}
                            onChange={(event) => {
                                form.clearErrors('department_id', 'position');
                                const nextDepartmentId = event.target.value;
                                const previousDepartment = departments.find(
                                    (item) =>
                                        String(item.id) ===
                                        form.data.department_id,
                                );
                                const nextDepartment = departments.find(
                                    (item) =>
                                        String(item.id) === nextDepartmentId,
                                );
                                const returningToOriginalDepartment =
                                    employee &&
                                    nextDepartmentId ===
                                        String(employee.department_id ?? '');
                                let recommendedModules = [
                                    ...form.data.module_access,
                                ];
                                if (
                                    previousDepartment?.module &&
                                    previousDepartment.module !==
                                        nextDepartment?.module
                                ) {
                                    recommendedModules =
                                        recommendedModules.filter(
                                            (module) =>
                                                module !==
                                                previousDepartment.module,
                                        );
                                }
                                if (
                                    nextDepartment?.module &&
                                    modules.some(
                                        (module) =>
                                            module.key ===
                                                nextDepartment.module &&
                                            module.available,
                                    ) &&
                                    !recommendedModules.includes(
                                        nextDepartment.module,
                                    )
                                ) {
                                    recommendedModules.push(
                                        nextDepartment.module,
                                    );
                                }
                                if (employee && returningToOriginalDepartment) {
                                    recommendedModules = [
                                        ...employee.module_access,
                                    ];
                                }
                                const retainedDepartmentScopes =
                                    form.data.department_access.filter((id) => {
                                        const scopedDepartment =
                                            departments.find(
                                                (item) =>
                                                    String(item.id) === id,
                                            );
                                        return (
                                            scopedDepartment?.module != null &&
                                            recommendedModules.includes(
                                                scopedDepartment.module,
                                            )
                                        );
                                    });
                                const nextDepartmentScopes =
                                    employee && returningToOriginalDepartment
                                        ? employee.department_access.map(String)
                                        : retainedDepartmentScopes;
                                form.setData({
                                    ...form.data,
                                    department_id: nextDepartmentId,
                                    position: '',
                                    module_access: recommendedModules,
                                    department_access: nextDepartmentScopes,
                                    department_transfer_reviewed: false,
                                    department_module_omission_confirmed: false,
                                });
                            }}
                        >
                            <option value="">
                                {isSuperAdmin || isAdmin
                                    ? 'Tanpa Department'
                                    : 'Pilih Department'}
                            </option>
                            {departments.map((department) => (
                                <option
                                    key={department.id}
                                    value={department.id}
                                >
                                    {department.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <InputError
                        className="mt-1"
                        message={form.errors.department_id}
                    />
                </div>
                <div>
                    <Field
                        label={`Jabatan${isSuperAdmin && !form.data.department_id ? ' (opsional)' : ' *'}`}
                    >
                        <input
                            id="employee-position"
                            type="text"
                            maxLength={100}
                            required={
                                isAdmin ||
                                isUser ||
                                Boolean(form.data.department_id)
                            }
                            className="field w-full"
                            value={form.data.position}
                            placeholder="Contoh: Finance Manager"
                            onChange={(event) => {
                                form.clearErrors('department_id', 'position');
                                form.setData('position', event.target.value);
                            }}
                        />
                    </Field>
                    <InputError
                        className="mt-1"
                        message={form.errors.position}
                    />
                </div>
                <div className="sm:col-span-2">
                    <Field label="Peran (Role) *">
                        <select
                            id="employee-role"
                            className="field w-full"
                            required={
                                !employee ||
                                !employee.has_legacy_role_assignment
                            }
                            value={form.data.role_slug}
                            onChange={(event) => {
                                form.clearErrors('department_id', 'position');
                                form.setData('role_slug', event.target.value);
                            }}
                        >
                            <option value="">
                                {employee?.has_legacy_role_assignment
                                    ? 'Pertahankan role kompatibilitas'
                                    : 'Pilih role'}
                            </option>
                            {roles.map((role) => (
                                <option
                                    key={role.slug}
                                    value={role.slug}
                                    disabled={!role.available}
                                >
                                    {role.name}
                                    {!role.available
                                        ? ' · belum diaktifkan'
                                        : ''}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Hak akses pengguna mengikuti peran yang dipilih dan
                        mengikuti role, sedangkan modul dapat dipilih untuk
                        setiap pengguna.
                    </p>
                    {roles.some((role) => !role.available) && (
                        <p className="mt-1 text-xs text-amber-800">
                            Role yang belum diaktifkan akan tersedia setelah
                            aktivasi RBAC.
                        </p>
                    )}
                    <InputError
                        className="mt-1"
                        message={form.errors.role_slug}
                    />
                </div>
            </div>
            {employee?.has_legacy_role_assignment && !employee.role_slug && (
                <p className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-amber-900">
                    Role kompatibilitas saat ini dipertahankan. Pilih role
                    bisnis hanya jika memang ingin melakukan perubahan
                    assignment.
                </p>
            )}
            {departmentChanged && (
                <section
                    className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950"
                    aria-labelledby="department-transfer-heading"
                >
                    <div>
                        <h3
                            id="department-transfer-heading"
                            className="font-semibold"
                        >
                            Tinjau perubahan Department dan akses
                        </h3>
                        <p className="mt-1">
                            Jabatan lama dikosongkan agar tidak terbawa ke
                            Department baru. Pilih jabatan aktif yang sesuai.
                            Module Access tetap ditentukan secara individual;
                            saran di bawah dapat disesuaikan sebelum disimpan.
                        </p>
                    </div>
                    {(isAdmin || isUser) && (
                        <div className="space-y-1">
                            <p>
                                Modul baru yang disarankan:{' '}
                                {targetModule
                                    ? (modules.find(
                                          (module) =>
                                              module.key === targetModule,
                                      )?.label ?? targetModule)
                                    : 'belum dipetakan'}
                                . Modul Department lama yang dipetakan
                                disarankan untuk dicabut. Akses modul tambahan
                                lainnya tetap dipertahankan.
                            </p>
                            <ul className="grid gap-1 sm:grid-cols-3">
                                <li>
                                    Ditambahkan:{' '}
                                    {addedModules.length
                                        ? addedModules
                                              .map(
                                                  (key) =>
                                                      modules.find(
                                                          (module) =>
                                                              module.key ===
                                                              key,
                                                      )?.label ?? key,
                                              )
                                              .join(', ')
                                        : '—'}
                                </li>
                                <li>
                                    Dicabut:{' '}
                                    {removedModules.length
                                        ? removedModules
                                              .map(
                                                  (key) =>
                                                      modules.find(
                                                          (module) =>
                                                              module.key ===
                                                              key,
                                                      )?.label ?? key,
                                              )
                                              .join(', ')
                                        : '—'}
                                </li>
                                <li>
                                    Dipertahankan:{' '}
                                    {retainedModules.length
                                        ? retainedModules
                                              .map(
                                                  (key) =>
                                                      modules.find(
                                                          (module) =>
                                                              module.key ===
                                                              key,
                                                      )?.label ?? key,
                                              )
                                              .join(', ')
                                        : '—'}
                                </li>
                            </ul>
                        </div>
                    )}
                    <label className="flex items-start gap-2">
                        <input
                            type="checkbox"
                            checked={form.data.department_transfer_reviewed}
                            onChange={(event) =>
                                form.setData(
                                    'department_transfer_reviewed',
                                    event.target.checked,
                                )
                            }
                        />
                        <span>
                            Saya telah meninjau Department, jabatan, dan
                            perubahan hak akses yang dirangkum di atas.
                        </span>
                    </label>
                    <InputError
                        message={form.errors.department_transfer_reviewed}
                    />
                    {targetModuleMissing && (
                        <div className="space-y-2 rounded-md border border-amber-400 p-3">
                            <p>
                                Modul {targetModule} belum dipilih. Pengguna
                                tidak akan memperoleh akses modul Department
                                baru tanpa pilihan Anda.
                            </p>
                            <label className="flex items-start gap-2">
                                <input
                                    type="checkbox"
                                    checked={
                                        form.data
                                            .department_module_omission_confirmed
                                    }
                                    onChange={(event) =>
                                        form.setData(
                                            'department_module_omission_confirmed',
                                            event.target.checked,
                                        )
                                    }
                                />
                                <span>
                                    Saya mengonfirmasi bahwa modul Department
                                    baru tidak diberikan kepada pengguna.
                                </span>
                            </label>
                            <InputError
                                message={
                                    form.errors
                                        .department_module_omission_confirmed
                                }
                            />
                        </div>
                    )}
                </section>
            )}
            {isAdmin && (
                <div className="space-y-2 sm:col-span-2">
                    <Field label="Cakupan Department *">
                        <p className="mb-2 text-sm text-muted-foreground">
                            Department utama hanya identitas jabatan dan tidak
                            memberi scope otomatis. Pilih Department data yang
                            boleh diakses bersama modulnya. Tanpa scope, Admin
                            tidak dapat membuka data bisnis.
                        </p>
                        <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            {departments.map((department) => {
                                const allowedByModule =
                                    department.module !== null &&
                                    form.data.module_access.includes(
                                        department.module,
                                    );
                                const checked =
                                    form.data.department_access.includes(
                                        String(department.id),
                                    );

                                return (
                                    <label
                                        key={department.id}
                                        className={`flex items-center gap-2 rounded-lg border border-divider p-3 text-sm ${!allowedByModule ? 'opacity-60' : ''}`}
                                    >
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            disabled={!allowedByModule}
                                            onChange={(event) => {
                                                const next = event.target
                                                    .checked
                                                    ? [
                                                          ...form.data
                                                              .department_access,
                                                          String(department.id),
                                                      ]
                                                    : form.data.department_access.filter(
                                                          (id) =>
                                                              id !==
                                                              String(
                                                                  department.id,
                                                              ),
                                                      );
                                                form.setData(
                                                    'department_access',
                                                    next,
                                                );
                                            }}
                                        />
                                        <span>{department.name}</span>
                                    </label>
                                );
                            })}
                        </div>
                    </Field>
                    <InputError
                        className="mt-1"
                        message={form.errors.department_access}
                    />
                </div>
            )}
            <div className="space-y-2 sm:col-span-2">
                <Field label="Hak Akses Modul">
                    <p className="mb-2 text-sm text-muted-foreground">
                        Pilih modul yang dapat dibuka. Akses tindakan tetap
                        mengikuti permission role. Tanpa pilihan, Admin/User
                        tidak mendapat akses modul.
                    </p>
                    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                        {modules.map((module) => {
                            const automatic = isSuperAdmin && module.available;
                            const alwaysOn = module.key === 'dashboard';
                            const checked =
                                automatic ||
                                alwaysOn ||
                                form.data.module_access.includes(module.key);
                            return (
                                <label
                                    key={module.key}
                                    className={`flex gap-2 rounded-lg border border-divider p-3 text-sm ${!module.available ? 'opacity-60' : ''}`}
                                >
                                    <input
                                        type="checkbox"
                                        checked={checked}
                                        disabled={
                                            !module.available ||
                                            automatic ||
                                            alwaysOn
                                        }
                                        onChange={(event) => {
                                            const next = event.target.checked
                                                ? [
                                                      ...form.data
                                                          .module_access,
                                                      module.key,
                                                  ]
                                                : form.data.module_access.filter(
                                                      (key) =>
                                                          key !== module.key,
                                                  );
                                            form.setData({
                                                ...form.data,
                                                module_access: next,
                                                department_access:
                                                    form.data.department_access.filter(
                                                        (id) => {
                                                            const department =
                                                                departments.find(
                                                                    (item) =>
                                                                        String(
                                                                            item.id,
                                                                        ) ===
                                                                        id,
                                                                );
                                                            return (
                                                                department?.module !=
                                                                    null &&
                                                                next.includes(
                                                                    department.module,
                                                                )
                                                            );
                                                        },
                                                    ),
                                            });
                                        }}
                                    />
                                    <span>
                                        <b>{module.label}</b>
                                        <span className="block text-xs text-muted-foreground">
                                            {module.available
                                                ? module.description
                                                : 'Belum memiliki enforcement backend.'}
                                        </span>
                                    </span>
                                </label>
                            );
                        })}
                    </div>
                    <InputError
                        className="mt-1"
                        message={form.errors.module_access}
                    />
                    <InputError
                        className="mt-1"
                        message={form.errors['module_access.0']}
                    />
                </Field>
            </div>
            {!employee && (
                <p className="rounded-lg border border-divider bg-muted/30 p-3 text-sm text-muted-foreground">
                    {emailVerificationEnabled
                        ? 'Email verifikasi akan dikirim. Password awal tidak dikirim melalui email dan wajib diganti pada login pertama.'
                        : 'Akun dapat digunakan setelah dibuat. Password awal tidak dikirim melalui email dan wajib diganti pada login pertama.'}
                </p>
            )}
            <Errors errors={form.errors} />
            <Button disabled={form.processing}>
                {form.processing
                    ? 'Menyimpan…'
                    : employee
                      ? 'Simpan perubahan'
                      : 'Buat pengguna'}
            </Button>
        </form>
    );
}

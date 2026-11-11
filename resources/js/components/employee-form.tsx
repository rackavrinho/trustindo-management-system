import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Errors, Field } from '@/components/workspace';
import {
    ModuleAccessCheckboxes,
    type ModuleAccessOption,
} from '@/components/module-access-checkboxes';
export type Options = {
    departments: { id: number; name: string }[];
    positions: { id: number; name: string; department_id: number }[];
    roles: { id: number; name: string }[];
    moduleAccessModules: ModuleAccessOption[];
};
export type Employee = {
    id: number;
    name: string;
    email: string;
    department: string | null;
    position: string | null;
    department_id: number | null;
    position_id: number | null;
    roles: { id: number; name: string; slug: string }[];
    module_access?: string[];
    module_access_configured?: boolean;
    is_active: boolean;
    is_email_verified: boolean;
    access?: {
        configured: boolean;
        role_permission_modules: string[];
        configured_modules: string[];
        effective_modules: string[];
    };
    last_active_at?: string | null;
    can_update?: boolean;
    can_deactivate?: boolean;
};
type EmployeeFormData = {
    name: string;
    email: string;
    department_id: string;
    position_id: string;
    role_ids: number[];
    module_access?: string[];
    module_access_action?: 'configure' | 'update';
};
export default function EmployeeForm({
    departments,
    positions,
    roles,
    moduleAccessModules,
    employee,
}: Options & { employee?: Employee }) {
    const [enableModuleRestriction, setEnableModuleRestriction] = useState(
        employee ? Boolean(employee.module_access_configured) : true,
    );
    const form = useForm<EmployeeFormData>({
        name: employee?.name ?? '',
        email: employee?.email ?? '',
        department_id: employee?.department_id
            ? String(employee.department_id)
            : '',
        position_id: employee?.position_id ? String(employee.position_id) : '',
        role_ids: employee?.roles.map((r) => r.id) ?? ([] as number[]),
        module_access: employee?.module_access ?? ([] as string[]),
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const selectedModules = form.data.module_access ?? [];
        const originalModules = employee?.module_access ?? [];
        const moduleAccessChanged =
            [...selectedModules].sort().join('|') !==
            [...originalModules].sort().join('|');
        const configureLegacy = Boolean(
            employee &&
            !employee.module_access_configured &&
            enableModuleRestriction,
        );
        const updateConfigured = Boolean(
            employee?.module_access_configured && moduleAccessChanged,
        );

        form.transform((data) => {
            const payload = { ...data };
            if (!employee || configureLegacy || updateConfigured) {
                payload.module_access_action =
                    employee?.module_access_configured ? 'update' : 'configure';
                payload.module_access = selectedModules;
            } else {
                delete payload.module_access_action;
                delete payload.module_access;
            }

            return payload;
        });

        if (employee) form.put(`/settings/users/${employee.id}`);
        else form.post('/settings/users', { onSuccess: () => form.reset() });
    };

    return (
        <form className="panel space-y-4 p-5" onSubmit={submit}>
            <h2 className="section-title">
                {employee ? 'Ubah data karyawan' : 'Buat akun karyawan'}
            </h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Nama">
                    <input
                        required
                        className="field"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </Field>
                <Field label="Email">
                    <input
                        type="email"
                        required
                        className="field"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </Field>
                <Field label="Departemen">
                    <select
                        required
                        className="field"
                        value={form.data.department_id}
                        onChange={(e) =>
                            form.setData({
                                ...form.data,
                                department_id: e.target.value,
                                position_id: '',
                            })
                        }
                    >
                        <option value="">Pilih departemen</option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>
                                {d.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Jabatan">
                    <select
                        required
                        className="field"
                        value={form.data.position_id}
                        onChange={(e) =>
                            form.setData('position_id', e.target.value)
                        }
                    >
                        <option value="">Pilih jabatan</option>
                        {positions
                            .filter(
                                (p) =>
                                    String(p.department_id) ===
                                    form.data.department_id,
                            )
                            .map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                    </select>
                </Field>
            </div>
            <fieldset>
                <legend className="label">Role</legend>
                <div className="flex flex-wrap gap-4">
                    {roles.map((r) => (
                        <label
                            key={r.id}
                            className="flex items-center gap-2 text-sm"
                        >
                            <input
                                type="checkbox"
                                checked={form.data.role_ids.includes(r.id)}
                                onChange={(e) =>
                                    form.setData(
                                        'role_ids',
                                        e.target.checked
                                            ? [...form.data.role_ids, r.id]
                                            : form.data.role_ids.filter(
                                                  (id) => id !== r.id,
                                              ),
                                    )
                                }
                            />
                            {r.name}
                        </label>
                    ))}
                </div>
            </fieldset>
            {employee && !employee.module_access_configured && (
                <label className="flex items-start gap-3 rounded-lg border border-border p-3 text-sm">
                    <input
                        type="checkbox"
                        className="mt-0.5 accent-blue-900"
                        checked={enableModuleRestriction}
                        onChange={(event) =>
                            setEnableModuleRestriction(event.target.checked)
                        }
                    />
                    <span>
                        <span className="block font-medium text-foreground">
                            Aktifkan pembatasan modul
                        </span>
                        <span className="mt-0.5 block text-xs text-muted-foreground">
                            Perlu tindakan ini untuk menyimpan pilihan modul
                            sebagai pembatas. Perubahan profil saja tetap
                            mengikuti Role.
                        </span>
                    </span>
                </label>
            )}
            <ModuleAccessCheckboxes
                modules={moduleAccessModules}
                selected={form.data.module_access ?? []}
                configured={
                    employee?.module_access_configured ||
                    enableModuleRestriction
                }
                disabled={Boolean(
                    employee &&
                    !employee.module_access_configured &&
                    !enableModuleRestriction,
                )}
                error={form.errors.module_access}
                onChange={(modules) => {
                    form.clearErrors('module_access');
                    form.setData('module_access', modules);
                }}
            />
            {(!departments.length || !positions.length || !roles.length) && (
                <p className="status-warning text-sm">
                    Data departemen, jabatan, dan role perlu disiapkan terlebih
                    dahulu.
                </p>
            )}
            <Errors errors={form.errors} />
            <p className="text-xs text-muted-foreground">
                Akun baru menerima tautan pengaturan password melalui layanan
                email perusahaan.
            </p>
            <Button disabled={form.processing}>
                {employee ? 'Simpan perubahan' : 'Buat akun'}
            </Button>
        </form>
    );
}

import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import InputError from '@/components/input-error';
import { Field } from '@/components/workspace';
import type { Options } from '@/components/employee-form';
import { ModuleAccessCheckboxes } from '@/components/module-access-checkboxes';

type EmployeeCreateData = {
    name: string;
    email: string;
    department_id: string;
    position_id: string;
    role_ids: number[];
    module_access: string[];
    module_access_action: 'configure';
};

export function EmployeeCreateDialog({
    departments,
    positions,
    roles,
    moduleAccessModules,
    open,
    onOpenChange,
}: Options & { open: boolean; onOpenChange: (open: boolean) => void }) {
    const form = useForm<EmployeeCreateData>({
        name: '',
        email: '',
        department_id: '',
        position_id: '',
        role_ids: [],
        module_access: [],
        module_access_action: 'configure',
    });
    const availablePositions = positions.filter(
        (position) =>
            String(position.department_id) === form.data.department_id,
    );

    const handleOpenChange = (nextOpen: boolean) => {
        if (form.processing) return;
        if (!nextOpen) form.resetAndClearErrors();
        onOpenChange(nextOpen);
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (form.processing) return;

        form.post('/settings/users', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                form.clearErrors();
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[calc(100dvh-2rem)] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Tambah Pengguna</DialogTitle>
                    <DialogDescription>
                        Lengkapi informasi akun, departemen, jabatan, dan role
                        pengguna.
                    </DialogDescription>
                </DialogHeader>

                <form className="space-y-4" onSubmit={submit}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <Field label="Nama *">
                                <input
                                    id="employee-name"
                                    className="field w-full"
                                    value={form.data.name}
                                    maxLength={150}
                                    required
                                    autoComplete="name"
                                    aria-invalid={Boolean(form.errors.name)}
                                    onChange={(event) => {
                                        form.clearErrors('name');
                                        form.setData(
                                            'name',
                                            event.target.value,
                                        );
                                    }}
                                />
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.name}
                            />
                        </div>

                        <div>
                            <Field label="Email *">
                                <input
                                    id="employee-email"
                                    type="email"
                                    className="field w-full"
                                    value={form.data.email}
                                    maxLength={254}
                                    required
                                    autoComplete="email"
                                    aria-invalid={Boolean(form.errors.email)}
                                    onChange={(event) => {
                                        form.clearErrors('email');
                                        form.setData(
                                            'email',
                                            event.target.value,
                                        );
                                    }}
                                />
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.email}
                            />
                        </div>

                        <div>
                            <Field label="Departemen *">
                                <select
                                    id="employee-department"
                                    className="field w-full"
                                    value={form.data.department_id}
                                    required
                                    aria-invalid={Boolean(
                                        form.errors.department_id,
                                    )}
                                    onChange={(event) => {
                                        form.clearErrors('department_id');
                                        form.clearErrors('position_id');
                                        form.setData({
                                            ...form.data,
                                            department_id: event.target.value,
                                            position_id: '',
                                        });
                                    }}
                                >
                                    <option value="">Pilih departemen</option>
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
                            <Field label="Jabatan *">
                                <select
                                    id="employee-position"
                                    className="field w-full"
                                    value={form.data.position_id}
                                    required
                                    disabled={!form.data.department_id}
                                    aria-invalid={Boolean(
                                        form.errors.position_id,
                                    )}
                                    onChange={(event) => {
                                        form.clearErrors('position_id');
                                        form.setData(
                                            'position_id',
                                            event.target.value,
                                        );
                                    }}
                                >
                                    <option value="">Pilih jabatan</option>
                                    {availablePositions.map((position) => (
                                        <option
                                            key={position.id}
                                            value={position.id}
                                        >
                                            {position.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <InputError
                                className="mt-1"
                                message={form.errors.position_id}
                            />
                        </div>
                    </div>

                    <fieldset>
                        <legend className="label">Role *</legend>
                        <div className="mt-2 flex flex-wrap gap-x-5 gap-y-3">
                            {roles.map((role) => (
                                <label
                                    key={role.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        checked={form.data.role_ids.includes(
                                            role.id,
                                        )}
                                        onChange={(event) => {
                                            form.clearErrors('role_ids');
                                            form.setData(
                                                'role_ids',
                                                event.target.checked
                                                    ? [
                                                          ...form.data.role_ids,
                                                          role.id,
                                                      ]
                                                    : form.data.role_ids.filter(
                                                          (id) =>
                                                              id !== role.id,
                                                      ),
                                            );
                                        }}
                                    />
                                    {role.name}
                                </label>
                            ))}
                        </div>
                        <InputError
                            className="mt-1"
                            message={form.errors.role_ids}
                        />
                    </fieldset>

                    <ModuleAccessCheckboxes
                        modules={moduleAccessModules}
                        selected={form.data.module_access}
                        error={form.errors.module_access}
                        onChange={(modules) => {
                            form.clearErrors('module_access');
                            form.setData('module_access', modules);
                        }}
                    />

                    {(!departments.length ||
                        !positions.length ||
                        !roles.length) && (
                        <p className="status-warning text-sm">
                            Data departemen, jabatan, dan role perlu disiapkan
                            terlebih dahulu.
                        </p>
                    )}

                    <p className="text-xs text-muted-foreground">
                        Pengguna baru menerima tautan email untuk mengatur
                        password.
                    </p>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                            onClick={() => handleOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing ? 'Menyimpan…' : 'Simpan Pengguna'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

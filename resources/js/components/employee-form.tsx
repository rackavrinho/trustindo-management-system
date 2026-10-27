import { useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Errors, Field } from '@/components/workspace';
export type Options = {
    departments: { id: number; name: string }[];
    positions: { id: number; name: string; department_id: number }[];
    roles: { id: number; name: string }[];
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
    is_active: boolean;
    is_email_verified: boolean;
};
export default function EmployeeForm({
    departments,
    positions,
    roles,
    employee,
}: Options & { employee?: Employee }) {
    const form = useForm({
        name: employee?.name ?? '',
        email: employee?.email ?? '',
        department_id: employee?.department_id
            ? String(employee.department_id)
            : '',
        position_id: employee?.position_id ? String(employee.position_id) : '',
        role_ids: employee?.roles.map((r) => r.id) ?? ([] as number[]),
    });
    return (
        <form
            className="panel space-y-4 p-5"
            onSubmit={(e) => {
                e.preventDefault();
                if (employee) form.put(`/settings/users/${employee.id}`);
                else
                    form.post('/settings/users', {
                        onSuccess: () => form.reset(),
                    });
            }}
        >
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
            {(!departments.length || !positions.length || !roles.length) && (
                <p className="text-sm text-amber-700">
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

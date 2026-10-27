import { Head, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Errors, Field, PageTitle } from '@/components/workspace';
type Setting = {
    key: string;
    description: string;
    value: string | null;
    is_masked: boolean;
};
function SettingForm({
    setting,
    canEdit,
}: {
    setting: Setting;
    canEdit: boolean;
}) {
    const form = useForm({ key: setting.key, value: setting.value ?? '' });
    return (
        <form
            className="panel space-y-4 p-6"
            onSubmit={(e) => {
                e.preventDefault();
                form.patch('/settings/system', { preserveScroll: true });
            }}
        >
            <Field label={setting.description}>
                <input
                    disabled={!canEdit}
                    className="field"
                    value={form.data.value}
                    type={setting.is_masked ? 'password' : 'text'}
                    onChange={(e) => form.setData('value', e.target.value)}
                    autoComplete="off"
                />
            </Field>
            <Errors errors={form.errors} />
            {canEdit && (
                <Button disabled={form.processing}>Simpan pengaturan</Button>
            )}
        </form>
    );
}
export default function Settings({
    settings,
    canEdit,
}: {
    settings: Setting[];
    canEdit: boolean;
}) {
    return (
        <>
            <Head title="Pengaturan Sistem" />
            <PageTitle
                title="Pengaturan Sistem"
                description="Konfigurasi yang diizinkan oleh kebijakan perusahaan."
            />
            <div className="space-y-4">
                {settings.map((setting) => (
                    <SettingForm
                        key={setting.key}
                        setting={setting}
                        canEdit={canEdit}
                    />
                ))}
            </div>
        </>
    );
}

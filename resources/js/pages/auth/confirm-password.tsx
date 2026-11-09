import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/password/confirm';

export default function ConfirmPassword() {
    return (
        <>
            <Head title="Konfirmasi kata sandi" />

            <Form {...store.form()} resetOnSuccess={['password']}>
                {({ processing, errors }) => (
                    <div className="space-y-6">
                        <div className="grid gap-2">
                            <Label
                                htmlFor="password"
                                className="text-sm font-medium text-[#172238] dark:text-[#edf3ff]"
                            >
                                Kata sandi
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder="Masukkan kata sandi Anda"
                                className="h-12 rounded-lg border-[#dce3ed] bg-[#f8fafc] pl-11 text-sm shadow-none placeholder:text-[#7b8798] focus-visible:border-[#0b3b68] focus-visible:ring-[#0b3b68]/15 dark:border-[#33415f] dark:bg-[#111a2f] dark:placeholder:text-[#94a3b8]"
                                required
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby={
                                    errors.password
                                        ? 'password-error'
                                        : undefined
                                }
                                autoComplete="current-password"
                                autoFocus
                            />

                            <InputError
                                id="password-error"
                                role="alert"
                                message={errors.password}
                            />
                        </div>

                        <div className="flex items-center">
                            <Button
                                type="submit"
                                className="h-12 w-full rounded-lg bg-[#0b3b68] text-base font-semibold text-white shadow-sm transition-colors hover:bg-[#084574] dark:text-white"
                                disabled={processing}
                                data-test="confirm-password-button"
                            >
                                {processing && <Spinner />}
                                <span aria-live="polite">
                                    {processing
                                        ? 'Sedang memeriksa…'
                                        : 'Konfirmasi kata sandi'}
                                </span>
                            </Button>
                        </div>
                    </div>
                )}
            </Form>
        </>
    );
}

ConfirmPassword.layout = {
    title: 'Konfirmasi kata sandi',
    description:
        'Konfirmasi kata sandi Anda sebelum melanjutkan ke pengaturan keamanan.',
};

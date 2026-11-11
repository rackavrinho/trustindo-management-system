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
                                className="text-sm font-medium text-foreground"
                            >
                                Kata sandi
                            </Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                placeholder="Masukkan kata sandi Anda"
                                className="h-12 rounded-lg border-input bg-muted pl-11 text-sm shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15"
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
                                className="h-12 w-full rounded-lg text-base font-semibold shadow-sm"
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

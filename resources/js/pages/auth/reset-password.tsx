import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { request, update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    return (
        <>
            <Head title="Atur ulang kata sandi" />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-5 sm:gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Alamat email</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={email}
                                className="h-14 rounded-lg border-input bg-muted px-4 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
                                aria-invalid={Boolean(errors.email)}
                                aria-describedby={
                                    errors.email ? 'email-error' : undefined
                                }
                                readOnly
                            />
                            <InputError
                                id="email-error"
                                role="alert"
                                message={errors.email}
                                className="mt-2"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Kata sandi baru</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                autoComplete="new-password"
                                showLeadingIcon={false}
                                className="h-14 rounded-lg border-input bg-muted px-4 pr-12 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
                                required
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby={
                                    errors.password
                                        ? 'password-error'
                                        : undefined
                                }
                                autoFocus
                                placeholder="Masukkan kata sandi baru"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                id="password-error"
                                role="alert"
                                message={errors.password}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Konfirmasi kata sandi
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                autoComplete="new-password"
                                showLeadingIcon={false}
                                className="h-14 rounded-lg border-input bg-muted px-4 pr-12 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
                                required
                                aria-invalid={Boolean(
                                    errors.password_confirmation,
                                )}
                                aria-describedby={
                                    errors.password_confirmation
                                        ? 'password-confirmation-error'
                                        : undefined
                                }
                                placeholder="Konfirmasi kata sandi"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                id="password-confirmation-error"
                                role="alert"
                                message={errors.password_confirmation}
                                className="mt-2"
                            />
                        </div>

                        <Button
                            type="submit"
                            className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                            disabled={processing}
                            data-test="reset-password-button"
                        >
                            {processing && <Spinner />}
                            <span aria-live="polite">
                                {processing
                                    ? 'Sedang menyimpan…'
                                    : 'Simpan kata sandi baru'}
                            </span>
                        </Button>
                    </div>
                )}
            </Form>
            <p className="mt-6 text-center text-sm text-muted-foreground">
                Tautan kedaluwarsa atau tidak valid?{' '}
                <TextLink href={request()}>Minta tautan baru</TextLink>
            </p>
        </>
    );
}

ResetPassword.layout = {
    title: 'Atur ulang kata sandi',
    description: 'Masukkan kata sandi baru Anda',
};

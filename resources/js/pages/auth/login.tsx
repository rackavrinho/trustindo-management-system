import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Login" />

            {status && (
                <div
                    role="status"
                    className="mb-6 rounded-xl border border-green-600/25 bg-green-600/10 p-4 text-sm text-green-800 dark:text-green-300"
                >
                    {status}
                </div>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                onError={() => document.getElementById('email')?.focus()}
                className="flex flex-col gap-5 sm:gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <fieldset
                            aria-busy={processing}
                            className="grid min-w-0 gap-5 sm:gap-6"
                        >
                            <legend className="sr-only">
                                Kredensial akun perusahaan
                            </legend>
                            <div className="grid gap-2">
                                <Label
                                    htmlFor="email"
                                    className="text-[15px] font-medium text-[#172238] sm:text-base"
                                >
                                    Alamat Email
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    name="email"
                                    required
                                    autoFocus
                                    autoComplete="email"
                                    autoCapitalize="none"
                                    spellCheck={false}
                                    aria-invalid={Boolean(errors.email)}
                                    aria-describedby={
                                        errors.email ? 'email-error' : undefined
                                    }
                                    className="h-14 rounded-lg border-[#dce3ed] bg-[#f0f1f3] px-4 text-[15px] shadow-none placeholder:text-[#7b8798] focus-visible:border-[#0b3b68] focus-visible:ring-[#0b3b68]/15 sm:text-base"
                                    placeholder="Masukkan alamat email"
                                />
                                <InputError
                                    id="email-error"
                                    role="alert"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label
                                        htmlFor="password"
                                        className="text-[15px] font-medium text-[#172238] sm:text-base"
                                    >
                                        Kata Sandi
                                    </Label>
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    showLeadingIcon={false}
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    className="h-14 rounded-lg border-[#dce3ed] bg-[#f0f1f3] px-4 pr-12 text-[15px] shadow-none placeholder:text-[#7b8798] focus-visible:border-[#0b3b68] focus-visible:ring-[#0b3b68]/15 sm:text-base"
                                    placeholder="Masukkan kata sandi"
                                />
                                <InputError
                                    id="password-error"
                                    role="alert"
                                    message={errors.password}
                                />
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        className="size-5 border-[#aab8d0]"
                                    />
                                    <Label
                                        htmlFor="remember"
                                        className="text-sm text-[#3d4b69]"
                                    >
                                        Ingat saya
                                    </Label>
                                </div>
                            </div>

                            <Button
                                type="submit"
                                className="h-14 w-full rounded-lg bg-[#0b3b68] text-base font-semibold text-white shadow-sm transition-colors hover:bg-[#084574]"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                <span aria-live="polite">
                                    {processing
                                        ? 'Sedang masuk…'
                                        : 'Masuk Sekarang'}
                                </span>
                            </Button>
                        </fieldset>
                        {canResetPassword && (
                            <div className="flex justify-center">
                                <TextLink
                                    href={request()}
                                    className="text-[15px] font-semibold text-[#0755a0] hover:text-[#0b3b68]"
                                >
                                    Lupa Password?
                                </TextLink>
                            </div>
                        )}
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Masuk ke akun Anda',
    description:
        'Gunakan akun perusahaan untuk mengakses ruang kerja TRUSTINDO AI.',
};

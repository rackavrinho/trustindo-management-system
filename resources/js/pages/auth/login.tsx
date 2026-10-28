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
            <Head title="Masuk" />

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
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <fieldset
                            aria-busy={processing}
                            className="grid min-w-0 gap-6"
                        >
                            <legend className="sr-only">
                                Kredensial akun perusahaan
                            </legend>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Alamat email</Label>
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
                                    className="h-12 bg-background"
                                    placeholder="nama@perusahaan.com"
                                />
                                <InputError
                                    id="email-error"
                                    role="alert"
                                    message={errors.email}
                                />
                            </div>

                            <div className="grid gap-2">
                                <div className="flex items-center">
                                    <Label htmlFor="password">Kata sandi</Label>
                                </div>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    required
                                    autoComplete="current-password"
                                    aria-invalid={Boolean(errors.password)}
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    className="h-12 bg-background"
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
                                    <Checkbox id="remember" name="remember" />
                                    <Label htmlFor="remember">Ingat saya</Label>
                                </div>
                                {canResetPassword && (
                                    <TextLink
                                        href={request()}
                                        className="text-sm dark:text-[#e8ecff]"
                                    >
                                        Lupa kata sandi?
                                    </TextLink>
                                )}
                            </div>

                            <Button
                                type="submit"
                                className="h-12 w-full dark:text-[#101529]"
                                disabled={processing}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                <span aria-live="polite">
                                    {processing ? 'Sedang masuk…' : 'Masuk'}
                                </span>
                            </Button>
                        </fieldset>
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

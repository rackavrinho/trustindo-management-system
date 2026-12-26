import { useEffect, useState } from 'react';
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
    loginThrottleSeconds?: number | null;
};

export default function Login({
    status,
    canResetPassword,
    loginThrottleSeconds,
}: Props) {
    const [cooldownSeconds, setCooldownSeconds] = useState(
        loginThrottleSeconds ?? 0,
    );

    useEffect(() => {
        const seconds = Math.max(0, loginThrottleSeconds ?? 0);
        setCooldownSeconds(seconds);
        if (seconds === 0) return;

        const unlockAt = Date.now() + seconds * 1000;
        const timer = window.setInterval(() => {
            const remaining = Math.max(
                0,
                Math.ceil((unlockAt - Date.now()) / 1000),
            );
            setCooldownSeconds(remaining);
            if (remaining === 0) window.clearInterval(timer);
        }, 250);

        return () => window.clearInterval(timer);
    }, [loginThrottleSeconds]);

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
                                    className="text-[15px] font-medium text-foreground sm:text-base"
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
                                    className="h-14 rounded-lg border-input bg-muted px-4 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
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
                                        className="text-[15px] font-medium text-foreground sm:text-base"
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
                                    className="h-14 rounded-lg border-input bg-muted px-4 pr-12 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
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
                                        className="size-5 border-input"
                                    />
                                    <Label
                                        htmlFor="remember"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Ingat saya
                                    </Label>
                                </div>
                            </div>

                            <Button
                                type="submit"
                                className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                                disabled={processing || cooldownSeconds > 0}
                                data-test="login-button"
                            >
                                {processing && <Spinner />}
                                <span aria-live="polite">
                                    {cooldownSeconds > 0
                                        ? `Tunggu ${cooldownSeconds} detik`
                                        : processing
                                          ? 'Sedang masuk…'
                                          : 'Masuk Sekarang'}
                                </span>
                            </Button>
                        </fieldset>
                        {canResetPassword && (
                            <div className="flex justify-center">
                                <TextLink
                                    href={request()}
                                    className="text-[15px] font-semibold text-primary hover:text-primary/80"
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

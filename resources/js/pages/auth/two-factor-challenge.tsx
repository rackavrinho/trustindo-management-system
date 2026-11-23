import { Form, Head, setLayoutProps } from '@inertiajs/react';
import { KeyRound, ShieldCheck } from 'lucide-react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { OTP_MAX_LENGTH } from '@/hooks/use-two-factor-auth';
import { store } from '@/routes/two-factor/login';

export default function TwoFactorChallenge() {
    const [showRecoveryInput, setShowRecoveryInput] = useState<boolean>(false);
    const [code, setCode] = useState<string>('');

    const authConfigContent = useMemo<{
        title: string;
        description: string;
        toggleText: string;
    }>(() => {
        if (showRecoveryInput) {
            return {
                title: 'Kode pemulihan',
                description:
                    'Masukkan salah satu kode pemulihan yang Anda simpan saat mengaktifkan verifikasi dua faktor.',
                toggleText: 'Gunakan kode autentikasi',
            };
        }

        return {
            title: 'Kode autentikasi',
            description: 'Masukkan kode dari aplikasi autentikator Anda.',
            toggleText: 'Gunakan kode pemulihan',
        };
    }, [showRecoveryInput]);

    setLayoutProps({
        title: authConfigContent.title,
        description: authConfigContent.description,
    });

    const toggleRecoveryMode = (clearErrors: () => void): void => {
        setShowRecoveryInput(!showRecoveryInput);
        clearErrors();
        setCode('');
    };

    return (
        <>
            <Head title="Autentikasi dua faktor" />

            <div className="space-y-7">
                <Form
                    {...store.form()}
                    className="space-y-6"
                    resetOnError
                    resetOnSuccess={!showRecoveryInput}
                >
                    {({ errors, processing, clearErrors }) => (
                        <>
                            <div className="flex items-start gap-3 rounded-xl border border-border bg-muted p-4 text-left">
                                <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent text-primary">
                                    {showRecoveryInput ? (
                                        <KeyRound className="size-4" />
                                    ) : (
                                        <ShieldCheck className="size-4" />
                                    )}
                                </span>
                                <div>
                                    <p className="text-sm font-semibold text-foreground">
                                        {showRecoveryInput
                                            ? 'Akses dengan kode pemulihan'
                                            : 'Verifikasi identitas Anda'}
                                    </p>
                                    <p className="mt-1 text-xs leading-5 text-muted-foreground">
                                        {authConfigContent.description}
                                    </p>
                                </div>
                            </div>

                            {showRecoveryInput ? (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="recovery_code"
                                            className="text-sm font-medium text-foreground"
                                        >
                                            Kode pemulihan
                                        </Label>
                                        <Input
                                            id="recovery_code"
                                            name="recovery_code"
                                            type="text"
                                            placeholder="Masukkan kode pemulihan"
                                            autoFocus={showRecoveryInput}
                                            required
                                            className="h-14 rounded-lg border-input bg-muted px-4 text-[15px] tracking-wide shadow-none focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
                                            autoComplete="off"
                                            spellCheck={false}
                                            autoCapitalize="none"
                                            aria-invalid={Boolean(
                                                errors.recovery_code,
                                            )}
                                            aria-describedby={
                                                errors.recovery_code
                                                    ? 'recovery-error'
                                                    : undefined
                                            }
                                        />
                                        <InputError
                                            id="recovery-error"
                                            role="alert"
                                            message={errors.recovery_code}
                                        />
                                    </div>
                                </>
                            ) : (
                                <div className="flex flex-col items-center justify-center gap-4 text-center">
                                    <Label
                                        htmlFor="code"
                                        className="text-sm font-medium text-foreground"
                                    >
                                        Kode autentikasi
                                    </Label>
                                    <div className="flex w-full items-center justify-center">
                                        <InputOTP
                                            id="code"
                                            name="code"
                                            autoComplete="one-time-code"
                                            inputMode="numeric"
                                            required
                                            aria-invalid={Boolean(errors.code)}
                                            aria-describedby={
                                                errors.code
                                                    ? 'code-error'
                                                    : undefined
                                            }
                                            maxLength={OTP_MAX_LENGTH}
                                            value={code}
                                            onChange={(value) => setCode(value)}
                                            disabled={processing}
                                            pattern={REGEXP_ONLY_DIGITS}
                                            autoFocus
                                            containerClassName="w-full justify-center"
                                        >
                                            <InputOTPGroup className="gap-0">
                                                {Array.from(
                                                    { length: OTP_MAX_LENGTH },
                                                    (_, index) => (
                                                        <InputOTPSlot
                                                            key={index}
                                                            index={index}
                                                            className="h-12 w-12 shrink-0 rounded-none bg-muted text-lg font-semibold text-foreground shadow-none first:rounded-none last:rounded-none sm:h-[52px] sm:w-[52px]"
                                                        />
                                                    ),
                                                )}
                                            </InputOTPGroup>
                                        </InputOTP>
                                    </div>
                                    <InputError
                                        id="code-error"
                                        role="alert"
                                        message={errors.code}
                                    />
                                </div>
                            )}

                            <Button
                                type="submit"
                                className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                                disabled={
                                    processing ||
                                    (!showRecoveryInput &&
                                        code.length !== OTP_MAX_LENGTH)
                                }
                            >
                                {processing && <Spinner />}
                                <span aria-live="polite">
                                    {processing
                                        ? 'Sedang memeriksa…'
                                        : 'Lanjutkan'}
                                </span>
                            </Button>

                            <div className="flex flex-col items-center gap-3 text-center">
                                <span className="text-xs text-muted-foreground">
                                    {showRecoveryInput
                                        ? 'Masih memiliki akses ke aplikasi autentikator?'
                                        : 'Tidak dapat menggunakan aplikasi autentikator?'}
                                </span>
                                <button
                                    type="button"
                                    className="cursor-pointer rounded-sm text-sm font-semibold text-primary underline decoration-primary/40 underline-offset-4 hover:text-primary/80 focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none disabled:cursor-wait"
                                    disabled={processing}
                                    onClick={() =>
                                        toggleRecoveryMode(clearErrors)
                                    }
                                >
                                    {authConfigContent.toggleText}
                                </button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

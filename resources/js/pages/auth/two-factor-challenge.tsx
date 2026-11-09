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
                            <div className="flex items-start gap-3 rounded-xl border border-[#dce6f4] bg-[#f5f8fd] p-4 text-left dark:border-[#33415f] dark:bg-[#18233d]">
                                <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg bg-[#e4edf9] text-[#0b3b68] dark:bg-[#243453] dark:text-blue-200">
                                    {showRecoveryInput ? (
                                        <KeyRound className="size-4" />
                                    ) : (
                                        <ShieldCheck className="size-4" />
                                    )}
                                </span>
                                <div>
                                    <p className="text-sm font-semibold text-[#172238] dark:text-[#edf3ff]">
                                        {showRecoveryInput
                                            ? 'Akses dengan kode pemulihan'
                                            : 'Verifikasi identitas Anda'}
                                    </p>
                                    <p className="mt-1 text-xs leading-5 text-[#657591] dark:text-[#aab8d0]">
                                        {authConfigContent.description}
                                    </p>
                                </div>
                            </div>

                            {showRecoveryInput ? (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="recovery_code"
                                            className="text-sm font-medium text-[#172238] dark:text-[#edf3ff]"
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
                                            className="h-12 rounded-lg border-[#dce3ed] bg-[#f8fafc] px-4 text-sm tracking-wide shadow-none focus-visible:border-[#0b3b68] focus-visible:ring-[#0b3b68]/15 dark:border-[#33415f] dark:bg-[#111a2f]"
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
                                        className="text-sm font-medium text-[#172238] dark:text-[#edf3ff]"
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
                                            containerClassName="gap-2 sm:gap-3"
                                        >
                                            <InputOTPGroup>
                                                {Array.from(
                                                    { length: OTP_MAX_LENGTH },
                                                    (_, index) => (
                                                        <InputOTPSlot
                                                            key={index}
                                                            index={index}
                                                            className="size-11 rounded-lg border-[#d3deed] bg-[#f8fafc] text-lg font-semibold text-[#142344] shadow-none first:rounded-lg last:rounded-lg sm:size-12 dark:border-[#33415f] dark:bg-[#111a2f] dark:text-white"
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
                                className="h-12 w-full rounded-lg bg-[#0b3b68] text-base font-semibold text-white shadow-sm transition-colors hover:bg-[#084574] dark:text-white"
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
                                <span className="text-xs text-[#7b8bab] dark:text-[#aab8d0]">
                                    {showRecoveryInput
                                        ? 'Masih memiliki akses ke aplikasi autentikator?'
                                        : 'Tidak dapat menggunakan aplikasi autentikator?'}
                                </span>
                                <button
                                    type="button"
                                    className="cursor-pointer rounded-sm text-sm font-semibold text-[#0755a0] underline decoration-[#9bb8dc] underline-offset-4 hover:text-[#0b3b68] focus-visible:ring-2 focus-visible:ring-[#0b3b68] focus-visible:outline-none disabled:cursor-wait dark:text-blue-300 dark:decoration-blue-700 dark:hover:text-blue-200"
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

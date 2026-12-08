// Components
import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({
    status,
    recoveryMode = 'email',
}: {
    status?: string;
    recoveryMode?: string;
}) {
    return (
        <>
            <Head title="Lupa Password?" />

            {recoveryMode !== 'email' ? (
                <div className="space-y-6">
                    <p className="text-center text-sm leading-6 text-muted-foreground">
                        Hubungi Super Admin perusahaan untuk melakukan reset
                        password akun Anda.
                    </p>
                    <div className="rounded-xl border border-border bg-muted/40 p-4 text-sm leading-6 text-muted-foreground">
                        <p>
                            Setelah password direset, Anda akan diberikan
                            password sementara dan diwajibkan menggantinya saat
                            login berikutnya.
                        </p>
                    </div>
                    <Button
                        asChild
                        className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                    >
                        <a href={login().url}>Kembali ke Login</a>
                    </Button>
                </div>
            ) : (
                <>
                    <p className="text-center text-sm leading-6 text-muted-foreground">
                        Masukkan email akun untuk menerima tautan pemulihan jika
                        alamat tersebut terdaftar.
                    </p>
                    {status && (
                        <div
                            role="status"
                            className="mb-6 rounded-xl border border-green-600/25 bg-green-600/10 p-4 text-sm text-green-800 dark:text-green-300"
                        >
                            {status}
                        </div>
                    )}

                    <div className="space-y-6">
                        <Form {...email.form()} className="flex flex-col gap-6">
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-3">
                                        <Label
                                            htmlFor="email"
                                            className="text-[15px] font-medium text-foreground sm:text-base"
                                        >
                                            Alamat email
                                        </Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            required
                                            autoComplete="email"
                                            autoCapitalize="none"
                                            spellCheck={false}
                                            aria-invalid={Boolean(errors.email)}
                                            aria-describedby={
                                                errors.email
                                                    ? 'email-error'
                                                    : undefined
                                            }
                                            className="h-14 rounded-lg border-input bg-muted px-4 text-[15px] shadow-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-primary/15 sm:text-base"
                                            autoFocus
                                            placeholder="nama@perusahaan.com"
                                        />

                                        <InputError
                                            id="email-error"
                                            role="alert"
                                            message={errors.email}
                                        />
                                    </div>

                                    <div>
                                        <Button
                                            type="submit"
                                            className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                                            disabled={processing}
                                            data-test="email-password-reset-link-button"
                                        >
                                            {processing && <Spinner />}
                                            <span aria-live="polite">
                                                {processing
                                                    ? 'Sedang mengirim…'
                                                    : 'Kirim tautan reset'}
                                            </span>
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>

                        <div className="space-x-1 text-center text-sm text-muted-foreground">
                            <span>Kembali ke</span>
                            <TextLink href={login()}>halaman masuk</TextLink>
                        </div>
                    </div>
                </>
            )}
        </>
    );
}

ForgotPassword.layout = {
    title: 'Lupa Password?',
    description: '',
};

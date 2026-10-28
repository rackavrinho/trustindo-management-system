// Components
import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verifikasi email" />

            {status === 'verification-link-sent' && (
                <div
                    role="status"
                    className="mb-6 rounded-xl border border-green-600/25 bg-green-600/10 p-4 text-sm text-green-800 dark:text-green-300"
                >
                    Permintaan pengiriman ulang tautan verifikasi telah
                    diproses. Periksa kotak masuk dan folder spam Anda.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing, errors }) => (
                    <>
                        <InputError role="alert" message={errors.email} />
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-12 w-full dark:text-[#101529]"
                        >
                            {processing && <Spinner />}
                            <span aria-live="polite">
                                {processing
                                    ? 'Sedang mengirim…'
                                    : 'Kirim ulang email verifikasi'}
                            </span>
                        </Button>

                        <TextLink
                            href={logout()}
                            as="button"
                            type="button"
                            disabled={processing}
                            className="mx-auto block text-sm dark:text-[#e8ecff]"
                        >
                            Keluar
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifikasi email',
    description:
        'Verifikasi alamat email melalui tautan yang dikirim ke email Anda.',
};

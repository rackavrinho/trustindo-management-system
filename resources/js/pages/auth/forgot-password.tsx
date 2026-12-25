import { Head } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { login } from '@/routes';

export default function ForgotPassword() {
    return (
        <>
            <Head title="Lupa Password?" />
            <div className="space-y-6">
                <p className="text-center text-sm leading-6 text-muted-foreground">
                    Hubungi Super Admin perusahaan untuk melakukan reset
                    password akun Anda.
                </p>
                <div className="rounded-xl border border-border bg-muted/40 p-4 text-sm leading-6 text-muted-foreground">
                    <p>
                        Setelah password direset, Anda akan diberikan password
                        sementara dan diwajibkan menggantinya saat login
                        berikutnya.
                    </p>
                </div>
                <Button
                    asChild
                    className="h-14 w-full rounded-lg text-base font-semibold shadow-sm"
                >
                    <a href={login().url}>Kembali ke Login</a>
                </Button>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Lupa Password?',
    description: '',
};

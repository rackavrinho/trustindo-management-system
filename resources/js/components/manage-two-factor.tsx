import { Form } from '@inertiajs/react';
import { KeyRound, ShieldCheck, Smartphone } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import TwoFactorRecoveryCodes from '@/components/two-factor-recovery-codes';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useTwoFactorAuth } from '@/hooks/use-two-factor-auth';
import { disable, enable } from '@/routes/two-factor';

export type Props = {
    canManageTwoFactor?: boolean;
    requiresConfirmation?: boolean;
    twoFactorEnabled?: boolean;
    twoFactorPending?: boolean;
};

export default function ManageTwoFactor(props: Props) {
    const requiresConfirmation = props.requiresConfirmation ?? false;
    const twoFactorEnabled = props.twoFactorEnabled ?? false;
    const twoFactorPending = props.twoFactorPending ?? false;

    const {
        qrCodeSvg,
        hasSetupData,
        manualSetupKey,
        clearSetupData,
        clearTwoFactorAuthData,
        fetchSetupData,
        recoveryCodesList,
        fetchRecoveryCodes,
        errors,
    } = useTwoFactorAuth();
    const setupPending = twoFactorPending || hasSetupData;
    const [showSetupModal, setShowSetupModal] = useState<boolean>(false);
    const [showGuide, setShowGuide] = useState(false);
    const prevTwoFactorEnabled = useRef(twoFactorEnabled);
    const [confirmDisable, setConfirmDisable] = useState(false);

    useEffect(() => {
        if (prevTwoFactorEnabled.current && !twoFactorEnabled) {
            clearTwoFactorAuthData();
        }

        prevTwoFactorEnabled.current = twoFactorEnabled;
    }, [twoFactorEnabled, clearTwoFactorAuthData]);

    useEffect(() => {
        const clearTemporaryState = () => {
            setShowSetupModal(false);
            setConfirmDisable(false);
            clearTwoFactorAuthData();
        };

        window.addEventListener(
            'trustindo:clear-two-factor-temporary-state',
            clearTemporaryState,
        );

        return () => {
            window.removeEventListener(
                'trustindo:clear-two-factor-temporary-state',
                clearTemporaryState,
            );
            clearTwoFactorAuthData();
        };
    }, [clearTwoFactorAuthData]);

    if (!(props.canManageTwoFactor ?? false)) {
        return null;
    }

    return (
        <div className="overflow-hidden rounded-xl border border-border bg-card">
            <header className="flex flex-wrap items-center justify-between gap-4 border-b border-border px-4 py-4 sm:px-5">
                <div className="flex min-w-0 items-start gap-3">
                    <div className="shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                        <ShieldCheck className="size-5" />
                    </div>
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="font-semibold">
                                Autentikasi Dua Faktor (2FA)
                            </h3>
                            <Badge
                                className={
                                    twoFactorEnabled
                                        ? 'rounded-full border-emerald-500/20 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'rounded-full'
                                }
                            >
                                {twoFactorEnabled
                                    ? 'Aktif'
                                    : setupPending
                                      ? 'Menunggu Konfirmasi'
                                      : 'Belum Aktif'}
                            </Badge>
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Tambahkan lapisan keamanan ekstra ke akun Anda
                            dengan verifikasi dua langkah saat login.
                        </p>
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-2 rounded-full border border-border px-3 py-1.5 text-sm">
                    <span
                        className={`size-2 rounded-full ${twoFactorEnabled ? 'bg-emerald-500' : 'bg-muted-foreground/50'}`}
                    />
                    <span>
                        {twoFactorEnabled ? '2FA Aktif' : '2FA Tidak Aktif'}
                    </span>
                </div>
            </header>
            {twoFactorEnabled ? (
                <>
                    <div className="grid divide-y divide-border md:grid-cols-3 md:divide-x md:divide-y-0">
                        <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                            <div className="h-fit shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                                <Smartphone className="size-5" />
                            </div>
                            <div className="min-w-0 space-y-2">
                                <h4 className="font-medium">
                                    Aplikasi Autentikator
                                </h4>
                                <p className="text-sm text-muted-foreground">
                                    Gunakan Google Authenticator, Microsoft
                                    Authenticator, atau Authy untuk membuat kode
                                    login.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setShowGuide(true)}
                                >
                                    Lihat Panduan
                                </Button>
                            </div>
                        </section>
                        <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                            <div className="h-fit shrink-0 rounded-lg bg-emerald-500/10 p-2.5 text-emerald-600 dark:text-emerald-400">
                                <ShieldCheck className="size-5" />
                            </div>
                            <div className="min-w-0 space-y-2">
                                <h4 className="font-medium">
                                    Perlindungan Aktif
                                </h4>
                                <p className="text-sm text-muted-foreground">
                                    Akun Anda dilindungi oleh verifikasi dua
                                    langkah. Kode autentikator diperlukan saat
                                    login.
                                </p>
                            </div>
                        </section>
                        <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                            <div className="h-fit shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                                <KeyRound className="size-5" />
                            </div>
                            <div className="min-w-0 space-y-2">
                                <h4 className="font-medium">Kode Pemulihan</h4>
                                <p className="text-sm text-muted-foreground">
                                    Simpan kode pemulihan di tempat aman untuk
                                    digunakan jika kehilangan akses ke aplikasi
                                    autentikator.
                                </p>
                                <TwoFactorRecoveryCodes
                                    recoveryCodesList={recoveryCodesList}
                                    fetchRecoveryCodes={fetchRecoveryCodes}
                                    errors={errors}
                                />
                            </div>
                        </section>
                    </div>
                    <div className="flex flex-wrap items-center justify-end gap-3 border-t border-border px-4 py-3 sm:px-5">
                        <Button
                            variant="destructive"
                            type="button"
                            onClick={() => setConfirmDisable(true)}
                        >
                            Nonaktifkan 2FA
                        </Button>
                    </div>
                </>
            ) : (
                <div className="grid divide-y divide-border md:grid-cols-3 md:divide-x md:divide-y-0">
                    <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                        <div className="h-fit shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                            <Smartphone className="size-5" />
                        </div>
                        <div className="space-y-2">
                            <h4 className="font-medium">
                                Aplikasi Autentikator
                            </h4>
                            <p className="text-sm text-muted-foreground">
                                Gunakan Google Authenticator, Microsoft
                                Authenticator, atau Authy.
                            </p>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => setShowGuide(true)}
                            >
                                Lihat Panduan
                            </Button>
                        </div>
                    </section>
                    <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                        <div className="h-fit shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                            <ShieldCheck className="size-5" />
                        </div>
                        <div className="space-y-2">
                            <h4 className="font-medium">
                                {hasSetupData
                                    ? 'Menunggu Konfirmasi'
                                    : 'Perlindungan Akun'}
                            </h4>
                            <p className="text-sm text-muted-foreground">
                                {hasSetupData
                                    ? 'Selesaikan pengaturan dengan memindai QR dan memasukkan kode verifikasi.'
                                    : 'Aktifkan verifikasi dua langkah untuk menambah perlindungan saat login.'}
                            </p>
                            {setupPending ? (
                                <Button
                                    size="sm"
                                    onClick={() => setShowSetupModal(true)}
                                >
                                    Lanjutkan pengaturan
                                </Button>
                            ) : (
                                <Form
                                    {...enable.form()}
                                    onSuccess={() => setShowSetupModal(true)}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Aktifkan 2FA
                                        </Button>
                                    )}
                                </Form>
                            )}
                        </div>
                    </section>
                    <section className="flex min-w-0 gap-3 p-4 sm:p-5">
                        <div className="h-fit shrink-0 rounded-lg bg-primary/10 p-2.5 text-primary dark:text-primary">
                            <KeyRound className="size-5" />
                        </div>
                        <div className="space-y-2">
                            <h4 className="font-medium">Kode Pemulihan</h4>
                            <p className="text-sm text-muted-foreground">
                                Kode pemulihan tersedia setelah autentikasi dua
                                faktor berhasil diaktifkan.
                            </p>
                        </div>
                    </section>
                </div>
            )}

            <TwoFactorSetupModal
                isOpen={showSetupModal}
                onClose={() => setShowSetupModal(false)}
                requiresConfirmation={requiresConfirmation}
                twoFactorEnabled={twoFactorEnabled}
                qrCodeSvg={qrCodeSvg}
                manualSetupKey={manualSetupKey}
                clearSetupData={clearSetupData}
                fetchSetupData={fetchSetupData}
                errors={errors}
            />
            <Dialog open={showGuide} onOpenChange={setShowGuide}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Panduan aplikasi autentikator</DialogTitle>
                        <DialogDescription>
                            Gunakan aplikasi autentikator untuk verifikasi dua
                            langkah saat masuk.
                        </DialogDescription>
                    </DialogHeader>
                    <ol className="list-decimal space-y-2 pl-5 text-sm text-muted-foreground">
                        <li>
                            Pasang Google Authenticator, Microsoft
                            Authenticator, atau Authy di perangkat Anda.
                        </li>
                        <li>
                            Aktifkan 2FA dan pindai QR code yang ditampilkan
                            pada proses pengaturan.
                        </li>
                        <li>
                            Masukkan kode enam digit dari aplikasi untuk
                            menyelesaikan konfirmasi.
                        </li>
                        <li>
                            Simpan kode pemulihan di tempat aman yang terpisah
                            dari perangkat Anda.
                        </li>
                    </ol>
                    <Button
                        type="button"
                        className="w-fit"
                        onClick={() => setShowGuide(false)}
                    >
                        Mengerti
                    </Button>
                </DialogContent>
            </Dialog>
            <Dialog open={confirmDisable} onOpenChange={setConfirmDisable}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Nonaktifkan autentikasi dua faktor?
                        </DialogTitle>
                        <DialogDescription>
                            Akun Anda tidak lagi meminta kode autentikator saat
                            login. Konfirmasi kata sandi akan tetap diberlakukan
                            oleh Fortify jika diwajibkan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </DialogClose>
                        <Form
                            {...disable.form()}
                            onSuccess={() => setConfirmDisable(false)}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing
                                        ? 'Menonaktifkan…'
                                        : 'Ya, nonaktifkan 2FA'}
                                </Button>
                            )}
                        </Form>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

import { router } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { logout } from '@/routes';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    restoreFocus: () => void;
};

export function LogoutConfirmationDialog({
    open,
    onOpenChange,
    restoreFocus,
}: Props) {
    const [processing, setProcessing] = useState(false);
    const [feedback, setFeedback] = useState<string | null>(null);
    const submitting = useRef(false);
    const cleanupMobileNavigation = useMobileNavigation();

    const close = () => {
        if (submitting.current) {
            return;
        }

        setFeedback(null);
        onOpenChange(false);
    };

    const confirmLogout = () => {
        if (submitting.current) {
            return;
        }

        submitting.current = true;
        setProcessing(true);
        setFeedback(null);
        cleanupMobileNavigation();
        router.flushAll();
        router.post(
            logout().url,
            {},
            {
                onSuccess: () => onOpenChange(false),
                onError: () => {
                    setFeedback('Logout gagal. Silakan coba kembali.');
                },
                onHttpException: () => {
                    setFeedback('Logout gagal. Silakan coba kembali.');
                    return false;
                },
                onNetworkError: () => {
                    setFeedback(
                        'Koneksi bermasalah. Periksa koneksi Anda lalu coba kembali.',
                    );
                    return false;
                },
                onFinish: () => {
                    submitting.current = false;
                    setProcessing(false);
                },
            },
        );
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(nextOpen) => {
                if (submitting.current) {
                    return;
                }
                if (!nextOpen) {
                    setFeedback(null);
                }
                onOpenChange(nextOpen);
            }}
        >
            <DialogContent
                className="max-w-[calc(100%-2rem)] gap-5 sm:max-w-md [&>button]:hidden"
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    restoreFocus();
                }}
                onEscapeKeyDown={(event) => {
                    if (submitting.current) event.preventDefault();
                }}
                onInteractOutside={(event) => {
                    if (submitting.current) event.preventDefault();
                }}
            >
                <DialogHeader>
                    <DialogTitle>Yakin ingin keluar?</DialogTitle>
                    <DialogDescription>
                        Anda akan keluar dari akun. Untuk mengakses kembali,
                        silakan masuk menggunakan akun Anda.
                    </DialogDescription>
                </DialogHeader>
                {feedback && (
                    <p
                        role="alert"
                        className="status-error status-error-bg rounded-md px-3 py-2 text-sm"
                    >
                        {feedback}
                    </p>
                )}
                <DialogFooter className="flex-col-reverse gap-2 sm:flex-row">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={close}
                        disabled={processing}
                        className="w-full sm:w-auto"
                    >
                        Batal
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        onClick={confirmLogout}
                        disabled={processing}
                        className="w-full sm:w-auto"
                    >
                        {processing && (
                            <LoaderCircle className="size-4 animate-spin" />
                        )}
                        {processing ? 'Memproses…' : 'Ya, Keluar'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

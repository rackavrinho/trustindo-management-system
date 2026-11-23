import { Form } from '@inertiajs/react';
import { Copy, Eye, RefreshCw } from 'lucide-react';
import { useState } from 'react';
import AlertError from '@/components/alert-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

type Props = {
    recoveryCodesList: string[];
    fetchRecoveryCodes: () => Promise<void>;
    errors: string[];
};

export default function TwoFactorRecoveryCodes({
    recoveryCodesList,
    fetchRecoveryCodes,
    errors,
}: Props) {
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [confirmRegenerate, setConfirmRegenerate] = useState(false);
    const [copied, setCopied] = useState(false);

    const showCodes = async () => {
        setOpen(true);
        setCopied(false);
        if (!recoveryCodesList.length) {
            setLoading(true);
            await fetchRecoveryCodes();
            setLoading(false);
        }
    };

    const copyCodes = async () => {
        try {
            await navigator.clipboard.writeText(recoveryCodesList.join('\n'));
            setCopied(true);
        } catch {
            setCopied(false);
        }
    };

    return (
        <>
            <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={showCodes}
            >
                <Eye className="size-4" /> Tampilkan Kode Pemulihan
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Kode Pemulihan</DialogTitle>
                        <DialogDescription>
                            Simpan kode ini di tempat aman. Setiap kode hanya
                            dapat digunakan satu kali.
                        </DialogDescription>
                    </DialogHeader>
                    {errors.length ? (
                        <AlertError errors={errors} />
                    ) : loading ? (
                        <div
                            className="space-y-2"
                            aria-label="Memuat kode pemulihan"
                        >
                            {Array.from({ length: 8 }, (_, index) => (
                                <div
                                    key={index}
                                    className="h-4 animate-pulse rounded bg-muted"
                                />
                            ))}
                        </div>
                    ) : (
                        <div
                            className="grid grid-cols-2 gap-2 rounded-lg bg-muted p-4 font-mono text-sm"
                            role="list"
                            aria-label="Daftar kode pemulihan"
                        >
                            {recoveryCodesList.map((code, index) => (
                                <div
                                    key={index}
                                    role="listitem"
                                    className="select-text"
                                >
                                    {code}
                                </div>
                            ))}
                        </div>
                    )}
                    <DialogFooter className="flex-wrap">
                        {!loading && recoveryCodesList.length > 0 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={copyCodes}
                            >
                                <Copy className="size-4" />{' '}
                                {copied ? 'Tersalin' : 'Salin kode'}
                            </Button>
                        )}
                        {!confirmRegenerate ? (
                            <Button
                                type="button"
                                variant="secondary"
                                onClick={() => setConfirmRegenerate(true)}
                            >
                                <RefreshCw className="size-4" /> Regenerasi kode
                            </Button>
                        ) : (
                            <>
                                <span className="w-full text-xs text-destructive">
                                    Kode lama akan tidak berlaku. Lanjutkan?
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfirmRegenerate(false)}
                                >
                                    Batal
                                </Button>
                                <Form
                                    {...regenerateRecoveryCodes.form()}
                                    options={{ preserveScroll: true }}
                                    onSuccess={async () => {
                                        setConfirmRegenerate(false);
                                        await fetchRecoveryCodes();
                                    }}
                                >
                                    {({ processing }) => (
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? 'Membuat kode…'
                                                : 'Konfirmasi regenerasi'}
                                        </Button>
                                    )}
                                </Form>
                            </>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

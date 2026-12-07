import { router } from '@inertiajs/react';
import { RotateCcw, Trash2 } from 'lucide-react';
import { useState } from 'react';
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

type Props = {
    type:
        | 'quotation'
        | 'purchase-request'
        | 'schedule'
        | 'vendor-quotation'
        | 'vendor-po'
        | 'customer'
        | 'supplier'
        | 'fleet-unit'
        | 'trucking-calculation'
        | 'trading-calculation';
    id: number;
    identifier: string;
    deleted: boolean;
};

export function BusinessDataLifecycleAction({
    type,
    id,
    identifier,
    deleted,
}: Props) {
    const [open, setOpen] = useState(false);
    const action = deleted ? 'Pulihkan' : 'Hapus';
    const documentType = {
        quotation: 'Quotation',
        'purchase-request': 'Purchase Request',
        schedule: 'Schedule',
        'vendor-quotation': 'Quotation Vendor',
        'vendor-po': 'Vendor Purchase Order',
        customer: 'Customer',
        supplier: 'Supplier/Vendor',
        'fleet-unit': 'Fleet Unit',
        'trucking-calculation': 'Kalkulasi Trucking',
        'trading-calculation': 'Kalkulasi Trading',
    }[type];
    const consequence = deleted
        ? 'Data akan dikembalikan ke daftar aktif setelah validasi integritas.'
        : 'Data akan dipindahkan ke daftar Terhapus dan dapat dipulihkan oleh pengguna yang berwenang.';

    const submit = () => {
        const url = `/business-data/${type}/${id}${deleted ? '/restore' : ''}`;
        const options = {
            preserveScroll: true,
            onFinish: () => setOpen(false),
        };
        if (deleted) {
            router.post(url, {}, options);
        } else {
            router.delete(url, options);
        }
    };

    return (
        <>
            <Button
                type="button"
                size="icon"
                variant="ghost"
                aria-label={`${action} ${identifier}`}
                title={`${action} ${identifier}`}
                onClick={() => setOpen(true)}
            >
                {deleted ? (
                    <RotateCcw aria-hidden="true" className="size-4" />
                ) : (
                    <Trash2 aria-hidden="true" className="size-4" />
                )}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{action} data?</DialogTitle>
                        <DialogDescription>
                            Jenis dokumen: {documentType}
                            <br />
                            Nomor atau identitas: {identifier}
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-sm text-muted-foreground">
                        {consequence}
                    </p>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button type="button" variant="outline">
                                Batal
                            </Button>
                        </DialogClose>
                        <Button
                            type="button"
                            variant={deleted ? 'default' : 'destructive'}
                            onClick={submit}
                        >
                            {deleted ? 'Pulihkan Data' : 'Hapus Data'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

import { Head } from '@inertiajs/react';
import {
    Archive,
    BrainCircuit,
    ChevronDown,
    FileScan,
    FileSpreadsheet,
    Mail,
    MessageCircle,
    Network,
    Route,
    Truck,
} from 'lucide-react';
import { useState } from 'react';
import { PageTitle } from '@/components/workspace';
import { cn } from '@/lib/utils';

type Integration = {
    id: string;
    title: string;
    description: string;
    icon: typeof Truck;
    accent?: 'green';
    disabled?: boolean;
};

const integrations: Integration[] = [
    {
        id: 'cartrack',
        title: 'Cartrack',
        description: 'Tidak digunakan sesuai arahan perusahaan',
        icon: Truck,
        disabled: true,
    },
    {
        id: 'locationiq',
        title: 'Peta & Perhitungan Rute — LocationIQ',
        description: 'Pencarian alamat dan jarak otomatis per segmen',
        icon: Route,
    },
    {
        id: 'ai',
        title: 'Otak AI',
        description: 'Model utama dan provider cadangan',
        icon: BrainCircuit,
    },
    {
        id: 'email',
        title: 'Email',
        description: 'Reset password dan pengiriman dokumen',
        icon: Mail,
    },
    {
        id: 'accurate',
        title: 'Accurate Online',
        description: 'Baca status invoice melalui sinkronisasi manual',
        icon: FileSpreadsheet,
    },
    {
        id: 'storage',
        title: 'Penyimpanan File',
        description: 'Laravel Local Storage untuk logo Profil Perusahaan',
        icon: Archive,
    },
    {
        id: 'whatsapp',
        title: 'WhatsApp & Notifikasi',
        description: 'Pesan operasional dan pemberitahuan otomatis',
        icon: MessageCircle,
    },
    {
        id: 'ocr',
        title: 'OCR & Pemindaian Dokumen',
        description: 'Pembacaan surat jalan dan invoice',
        icon: FileScan,
    },
    {
        id: 'webhook',
        title: 'Webhook & Sistem Eksternal',
        description: 'Pertukaran data dengan aplikasi lain',
        icon: Network,
    },
];

type FileStorageStatus = {
    publicDiskDriver: string;
    publicStorageLinked: boolean;
};

function IntegrationRow({
    integration,
    fileStorage,
}: {
    integration: Integration;
    fileStorage: FileStorageStatus;
}) {
    const [open, setOpen] = useState(false);
    const Icon = integration.icon;
    const isFileStorage = integration.id === 'storage';
    const isDisabled = integration.disabled === true;
    const storageStatus =
        fileStorage.publicDiskDriver === 'local'
            ? fileStorage.publicStorageLinked
                ? 'Aktif · lokal'
                : 'Link publik belum tersedia'
            : `Driver ${fileStorage.publicDiskDriver}`;

    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
            <button
                type="button"
                disabled={isDisabled}
                className="flex min-h-[72px] w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:gap-4 sm:px-5"
                aria-expanded={open}
                aria-controls={`integration-${integration.id}`}
                onClick={() => setOpen((value) => !value)}
            >
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400',
                        integration.accent === 'green' &&
                            !isDisabled &&
                            'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
                    )}
                >
                    <Icon size={18} aria-hidden="true" />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="block text-sm font-semibold text-foreground">
                        {integration.title}
                    </span>
                    <span className="mt-0.5 block text-xs text-muted-foreground">
                        {integration.description}
                    </span>
                </span>
                <span
                    className={cn(
                        'inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-medium sm:text-xs',
                        isFileStorage &&
                            fileStorage.publicDiskDriver === 'local' &&
                            fileStorage.publicStorageLinked
                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                            : isDisabled
                              ? 'bg-muted text-muted-foreground'
                              : 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
                    )}
                >
                    <span
                        className={cn(
                            'size-1.5 rounded-full',
                            isFileStorage &&
                                fileStorage.publicDiskDriver === 'local' &&
                                fileStorage.publicStorageLinked
                                ? 'bg-emerald-500'
                                : isDisabled
                                  ? 'bg-muted-foreground'
                                  : 'bg-amber-500',
                        )}
                    />
                    {isFileStorage ? storageStatus : 'Belum dikonfigurasi'}
                </span>
                <ChevronDown
                    size={16}
                    aria-hidden="true"
                    className={cn(
                        'ml-1 shrink-0 text-muted-foreground transition-transform',
                        open && 'rotate-180',
                    )}
                />
            </button>
            {open && (
                <div
                    id={`integration-${integration.id}`}
                    className="border-t border-border bg-muted/20 px-4 py-4 sm:px-5 sm:py-5"
                >
                    {isDisabled ? (
                        <p className="text-sm text-muted-foreground">
                            Cartrack dinonaktifkan dan tidak digunakan oleh
                            Monitoring Armada.
                        </p>
                    ) : isFileStorage ? (
                        <>
                            <p className="text-sm font-medium">
                                Penyimpanan aktif
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Driver public: {fileStorage.publicDiskDriver}.
                                Logo dokumen Profil Perusahaan disimpan di{' '}
                                <code>storage/app/public</code> dan disajikan
                                melalui <code>public/storage</code>.
                                {fileStorage.publicDiskDriver === 'local' &&
                                !fileStorage.publicStorageLinked
                                    ? ' Jalankan php artisan storage:link untuk mengaktifkan akses web.'
                                    : ''}
                            </p>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Upload dokumen untuk modul lain belum tersedia.
                                File lokal tidak persisten lintas penggantian
                                instance server.
                            </p>
                        </>
                    ) : (
                        <>
                            <p className="text-sm font-medium">
                                Konfigurasi {integration.title}
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Integrasi ini belum dikonfigurasi. Pengaturan
                                kredensial dan koneksi akan tersedia setelah
                                provider diaktifkan.
                            </p>
                        </>
                    )}
                </div>
            )}
        </section>
    );
}

export default function Integrations({
    canEdit,
    fileStorage,
}: {
    canEdit: boolean;
    fileStorage: FileStorageStatus;
}) {
    return (
        <>
            <Head title="Integrasi & API" />
            <div className="mb-2 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p className="text-xs text-muted-foreground">Pengaturan</p>
                    <PageTitle
                        title="Integrasi & API"
                        description="Kelola koneksi pihak ketiga dari satu tempat"
                    />
                </div>
            </div>
            <div className="space-y-2.5" aria-label="Daftar integrasi">
                {integrations.map((integration) => (
                    <IntegrationRow
                        key={integration.id}
                        integration={integration}
                        fileStorage={fileStorage}
                    />
                ))}
            </div>
            {!canEdit && (
                <p className="mt-4 text-xs text-muted-foreground">
                    Akses baca saja — Anda dapat melihat status integrasi.
                </p>
            )}
        </>
    );
}

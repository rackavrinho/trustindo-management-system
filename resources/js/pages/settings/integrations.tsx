import { Head, Link } from '@inertiajs/react';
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
};

const integrations: Integration[] = [
    {
        id: 'cartrack',
        title: 'Cartrack — GPS kendaraan & monitoring bahan bakar',
        description:
            'Posisi armada dan informasi bahan bakar sesuai ketersediaan API',
        icon: Truck,
        accent: 'green',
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
        description: 'Dokumen, logo, lampiran, dan foto',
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

function IntegrationRow({ integration }: { integration: Integration }) {
    const [open, setOpen] = useState(false);
    const Icon = integration.icon;

    return (
        <section className="overflow-hidden rounded-2xl border border-border bg-card shadow-sm">
            <button
                type="button"
                className="flex min-h-[72px] w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:gap-4 sm:px-5"
                aria-expanded={open}
                aria-controls={`integration-${integration.id}`}
                onClick={() => setOpen((value) => !value)}
            >
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400',
                        integration.accent === 'green' &&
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
                <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-amber-500/10 px-2.5 py-1 text-[10px] font-medium text-amber-700 sm:text-xs dark:text-amber-300">
                    <span className="size-1.5 rounded-full bg-amber-500" />
                    Belum dikonfigurasi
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
                    <p className="text-sm font-medium">
                        Konfigurasi {integration.title}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Integrasi ini belum dikonfigurasi. Pengaturan kredensial
                        dan koneksi akan tersedia setelah provider diaktifkan.
                    </p>
                </div>
            )}
        </section>
    );
}

export default function Integrations({ canEdit }: { canEdit: boolean }) {
    return (
        <>
            <Head title="Integrasi & API" />
            <div className="mb-2 flex flex-wrap items-center justify-between gap-4">
                <div>
                    <Link
                        href="/settings"
                        className="mb-4 inline-flex items-center gap-2 rounded text-sm text-primary focus-visible:ring-2 focus-visible:ring-ring"
                    >
                        ‹ Kembali ke Settings
                    </Link>
                    <p className="text-xs text-muted-foreground">Settings</p>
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

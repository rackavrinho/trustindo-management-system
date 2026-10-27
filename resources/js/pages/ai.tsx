import { Head } from '@inertiajs/react';
import { Agents, PageTitle } from '@/components/workspace';
import type { Department } from '@/components/workspace';
export default function Ai({ departments }: { departments: Department[] }) {
    return (
        <>
            <Head title="AI Manager" />
            <PageTitle
                title="AI Manager"
                description="Pusat koordinasi asisten AI departemen."
            />
            <div className="panel mb-6 p-6">
                <h2 className="font-semibold">
                    Integrasi AI belum dikonfigurasi
                </h2>
                <p className="mt-3 text-sm text-muted-foreground">
                    Percakapan, akses data, dan perintah AI akan diaktifkan
                    setelah validasi kebutuhan dan pengaturan layanan. Tidak ada
                    permintaan yang dikirim ke OpenAI pada tahap ini.
                </p>
            </div>
            <Agents departments={departments} />
        </>
    );
}

import { Head, Link, usePage } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { Auth } from '@/types/auth';

const areas = [
    {
        title: 'Administrasi',
        items: ['Karyawan', 'Presensi Karyawan', 'Cuti'],
    },
    {
        title: 'Pengembangan SDM',
        items: ['Training Karyawan', 'Medical'],
    },
    { title: 'General Affairs', items: ['Barang Perusahaan'] },
];

export default function HrgaFoundation() {
    const { auth } = usePage<{ auth: Auth }>().props;
    return (
        <AppLayout>
            <Head title="HR & GA" />
            <main className="mx-auto max-w-6xl p-6">
                <h1 className="type-page-title">HR &amp; GA</h1>
                <p className="mt-2 max-w-3xl text-sm text-muted-foreground">
                    Fondasi navigasi tersedia. Halaman domain dan pengelolaan
                    data belum tersedia.
                </p>
                <div className="mt-6 grid gap-4 md:grid-cols-3">
                    {areas.map((area) => (
                        <Card key={area.title}>
                            <CardHeader>
                                <CardTitle>{area.title}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ul className="space-y-2 text-sm text-muted-foreground">
                                    {area.items.map((item) => {
                                        const route =
                                            item === 'Karyawan'
                                                ? '/hr-ga/employees'
                                                : item === 'Presensi Karyawan'
                                                  ? '/hr-ga/attendance'
                                                  : item === 'Cuti'
                                                    ? '/hr-ga/leave'
                                                    : null;
                                        const allowed =
                                            item === 'Karyawan'
                                                ? auth.canViewEmployees
                                                : item === 'Presensi Karyawan'
                                                  ? auth.canViewAttendance
                                                  : item === 'Cuti'
                                                    ? auth.canViewLeave
                                                    : false;
                                        return (
                                            <li key={item}>
                                                {route && allowed ? (
                                                    <Link
                                                        className="text-primary hover:underline"
                                                        href={route}
                                                    >
                                                        {item} — Tersedia
                                                    </Link>
                                                ) : (
                                                    `${item} — ${route ? 'Akses terbatas' : 'Belum tersedia'}`
                                                )}
                                            </li>
                                        );
                                    })}
                                </ul>
                            </CardContent>
                        </Card>
                    ))}
                </div>
            </main>
        </AppLayout>
    );
}

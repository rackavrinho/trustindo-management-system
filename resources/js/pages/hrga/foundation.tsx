import { Head, Link, usePage } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Auth } from '@/types/auth';

type HrgaPermission =
    | 'canViewEmployees'
    | 'canViewAttendance'
    | 'canViewLeave'
    | 'canViewEmployeeTrainings'
    | 'canViewMedicalRecords'
    | 'canViewCompanyAssets';

const areas = [
    {
        title: 'Administrasi',
        items: [
            {
                title: 'Karyawan',
                href: '/hr-ga/employees',
                permission: 'canViewEmployees',
            },
            {
                title: 'Presensi Karyawan',
                href: '/hr-ga/attendance',
                permission: 'canViewAttendance',
            },
            { title: 'Cuti', href: '/hr-ga/leave', permission: 'canViewLeave' },
        ],
    },
    {
        title: 'Pengembangan SDM',
        items: [
            {
                title: 'Training Karyawan',
                href: '/hr-ga/training',
                permission: 'canViewEmployeeTrainings',
            },
            {
                title: 'Medical',
                href: '/hr-ga/medical',
                permission: 'canViewMedicalRecords',
            },
        ],
    },
    {
        title: 'General Affairs',
        items: [
            {
                title: 'Barang Perusahaan',
                href: '/hr-ga/company-assets',
                permission: 'canViewCompanyAssets',
            },
        ],
    },
] as const;

export default function HrgaFoundation() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const visibleAreas = areas
        .map((area) => ({
            ...area,
            items: area.items.filter(
                (item) => auth[item.permission as HrgaPermission],
            ),
        }))
        .filter((area) => area.items.length > 0);

    return (
        <div className="min-w-0 space-y-6">
            <Head title="HR & GA" />
            <section>
                <h1 className="type-page-title">HR &amp; GA</h1>
                <p className="mt-2 max-w-3xl text-sm text-muted-foreground">
                    Administrasi karyawan, pengembangan SDM, dan General
                    Affairs.
                </p>
                {visibleAreas.length > 0 ? (
                    <div className="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {visibleAreas.map((area) => (
                            <Card key={area.title}>
                                <CardHeader>
                                    <CardTitle>{area.title}</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="space-y-2 text-sm">
                                        {area.items.map((item) => (
                                            <li key={item.title}>
                                                <Link
                                                    className="text-primary hover:underline"
                                                    href={item.href}
                                                >
                                                    {item.title}
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <p className="mt-6 rounded-lg border border-border bg-card p-4 text-sm text-muted-foreground">
                        Anda belum memiliki akses ke submenu HR &amp; GA.
                    </p>
                )}
            </section>
        </div>
    );
}

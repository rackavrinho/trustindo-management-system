import { Head, Link, usePage } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import { PageTitle } from '@/components/workspace';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Auth } from '@/types/auth';

const qmsAreas = [
    {
        title: 'Problem Record',
        description: 'Administrasi pencatatan masalah QMS.',
    },
    {
        title: 'Internal Audit',
        description: 'Pencatatan audit internal belum tersedia.',
    },
];

export default function QmsFoundation() {
    const { auth } = usePage<{ auth: Auth }>().props;

    return (
        <div className="min-w-0 space-y-6">
            <Head title="QMS" />
            <PageTitle
                title="Quality Management System"
                description="Administrasi Problem Record dan Internal Audit tersedia sesuai permission yang diberikan."
            />
            <div className="grid gap-4 md:grid-cols-2">
                {qmsAreas.map((area) => (
                    <Card key={area.title}>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <ClipboardList
                                    aria-hidden="true"
                                    className="size-5 text-muted-foreground"
                                />
                                {area.title}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {area.title === 'Problem Record' &&
                            auth.canViewProblemRecords ? (
                                <Link
                                    href="/qms/problem-records"
                                    className="text-sm text-primary hover:underline"
                                >
                                    Buka Problem Record
                                </Link>
                            ) : area.title === 'Internal Audit' &&
                              auth.canViewInternalAudits ? (
                                <Link
                                    href="/qms/internal-audits"
                                    className="text-sm text-primary hover:underline"
                                >
                                    Buka administrasi Internal Audit
                                </Link>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    {area.description}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>
        </div>
    );
}

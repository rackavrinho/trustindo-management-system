import { Head, Link, router, usePage } from '@inertiajs/react';
import EmployeeForm from '@/components/employee-form';
import type { Employee, Options } from '@/components/employee-form';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
export default function UserShow({
    employee,
    canUpdate,
    canDeactivate,
    canReactivate,
    restorationReviewRequired,
    restorationAccessIssues,
    ...options
}: Options & {
    employee: Employee;
    canUpdate: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
    restorationReviewRequired: boolean;
    restorationAccessIssues: string[];
}) {
    const page = usePage<{ errors?: Record<string, string> }>();

    return (
        <div className="space-y-5">
            <Head title={employee.name} />
            <PageTitle title={employee.name} description={employee.email} />
            {canUpdate ? (
                <EmployeeForm {...options} employee={employee} />
            ) : (
                <section className="panel p-6">
                    <p>{employee.roles.map((r) => r.name).join(', ')}</p>
                    <p>{employee.department ?? 'Belum memiliki departemen'}</p>
                </section>
            )}
            <section className="panel p-6">
                <p className="mb-4">
                    Status akun:{' '}
                    <b>{employee.is_active ? 'Aktif' : 'Nonaktif'}</b>
                </p>
                {employee.is_active && canDeactivate && (
                    <Button
                        variant="destructive"
                        onClick={() => {
                            if (
                                window.confirm(
                                    `Nonaktifkan akun ${employee.name}? Sesi aktifnya akan dicabut.`,
                                )
                            )
                                router.patch(
                                    `/settings/users/${employee.id}/deactivate`,
                                );
                        }}
                    >
                        Nonaktifkan akun
                    </Button>
                )}
                {!employee.is_active && canReactivate && (
                    <Button
                        onClick={() =>
                            router.patch(
                                `/settings/users/${employee.id}/reactivate`,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Aktifkan kembali
                    </Button>
                )}
                {restorationReviewRequired && (
                    <div
                        className="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900"
                        role="status"
                    >
                        <p className="font-semibold">
                            Pemeriksaan akses diperlukan
                        </p>
                        <p className="mt-1">
                            Akun tetap nonaktif sampai role, Department,
                            jabatan, module access, dan Department scope
                            memenuhi kebijakan.
                        </p>
                        {restorationAccessIssues.length > 0 ? (
                            <ul className="mt-2 list-disc space-y-1 pl-5">
                                {restorationAccessIssues.map((issue) => (
                                    <li key={issue}>{issue}</li>
                                ))}
                            </ul>
                        ) : !canReactivate ? (
                            <p className="mt-2">
                                Konfigurasi akses memenuhi persyaratan, tetapi
                                capability aktivasi belum tersedia bagi akun
                                Anda.
                            </p>
                        ) : (
                            <p className="mt-2">
                                Konfigurasi akses memenuhi persyaratan. Akun
                                dapat diaktifkan kembali oleh Super Admin yang
                                berwenang.
                            </p>
                        )}
                        {canUpdate && (
                            <Link
                                className="mt-3 inline-block font-semibold underline"
                                href={`/settings/users/${employee.id}#employee-access-form`}
                            >
                                Periksa konfigurasi akses
                            </Link>
                        )}
                        {page.props.errors?.restoration_access && (
                            <p className="mt-2 font-semibold" role="alert">
                                {page.props.errors.restoration_access}
                            </p>
                        )}
                    </div>
                )}
            </section>
        </div>
    );
}

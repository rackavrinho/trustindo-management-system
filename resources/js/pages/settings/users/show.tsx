import { Head, Link, router } from '@inertiajs/react';
import EmployeeForm from '@/components/employee-form';
import type { Employee, Options } from '@/components/employee-form';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';
export default function UserShow({
    employee,
    canUpdate,
    canDeactivate,
    canReactivate,
    ...options
}: Options & {
    employee: Employee;
    canUpdate: boolean;
    canDeactivate: boolean;
    canReactivate: boolean;
}) {
    return (
        <div className="space-y-5">
            <Head title={employee.name} />
            <Link href="/settings/users" className="text-primary">
                ← Daftar pengguna
            </Link>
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
                            )
                        }
                    >
                        Aktifkan kembali
                    </Button>
                )}
            </section>
        </div>
    );
}

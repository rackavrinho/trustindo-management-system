import { Head, Link } from '@inertiajs/react';
import EmployeeForm from '@/components/employee-form';
import type { Options } from '@/components/employee-form';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

export default function UserCreate(options: Options) {
    return (
        <div className="min-w-0 space-y-5">
            <Head title="Tambah Pengguna" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Tambah Pengguna"
                    description="Buat akun dengan password awal, Department, jabatan manual, dan satu role bisnis."
                />
                <Button asChild variant="outline">
                    <Link href="/settings/users">Kembali ke daftar</Link>
                </Button>
            </div>
            <EmployeeForm {...options} />
        </div>
    );
}

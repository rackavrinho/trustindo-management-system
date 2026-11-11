import { Head, Link } from '@inertiajs/react';
import EmployeeForm from '@/components/employee-form';
import type { Options } from '@/components/employee-form';
import { Button } from '@/components/ui/button';
import { PageTitle } from '@/components/workspace';

export default function UserCreate(options: Options) {
    return (
        <div className="min-w-0 space-y-5">
            <Head title="Buat Akun Karyawan" />
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <PageTitle
                    title="Buat Akun Karyawan"
                    description="Tambahkan akun karyawan dan atur departemen, jabatan, serta hak aksesnya."
                />
                <Button asChild variant="outline">
                    <Link href="/settings/users">Kembali ke daftar</Link>
                </Button>
            </div>
            <EmployeeForm {...options} />
        </div>
    );
}

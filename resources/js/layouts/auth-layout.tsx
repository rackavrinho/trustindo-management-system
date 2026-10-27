import { Link } from '@inertiajs/react';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid min-h-screen lg:grid-cols-2">
            <aside className="brand-auth hidden flex-col justify-between p-12 text-white lg:flex">
                <img
                    src="/brand/trustindo-logo-v2.jpeg"
                    alt="Trustindo Abadi Makmur"
                    className="brand-logo w-full max-w-md"
                />
                <div>
                    <span className="text-xs tracking-widest text-[#a7f279]">
                        ENTERPRISE WORKSPACE
                    </span>
                    <h2 className="mt-5 text-4xl leading-tight font-semibold">
                        Ruang kerja, terhubung.
                        <br />
                        Bersama TRUSTINDO AI.
                    </h2>
                    <p className="mt-6 max-w-md text-blue-100">
                        Satu tempat untuk mengelola pekerjaan, dokumen, dan
                        kolaborasi antar departemen.
                    </p>
                </div>
                <p className="text-xs text-blue-200">
                    © {new Date().getFullYear()} PT Trustindo Abadi Makmur
                </p>
            </aside>
            <main className="flex items-center justify-center p-6 md:p-12">
                <div className="w-full max-w-sm">
                    <Link href="/login">
                        <img
                            src="/brand/trustindo-logo-v2.jpeg"
                            alt="Trustindo Abadi Makmur"
                            className="brand-logo mb-10 w-full lg:hidden"
                        />
                    </Link>
                    <h1 className="mb-3 text-2xl font-bold">{title}</h1>
                    <p className="mb-8 text-sm text-muted-foreground">
                        {description}
                    </p>
                    {children}
                    <p className="mt-8 text-xs text-muted-foreground">
                        Akses akun disediakan oleh Super Admin perusahaan.
                    </p>
                </div>
            </main>
        </div>
    );
}

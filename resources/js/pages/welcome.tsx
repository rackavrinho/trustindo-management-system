import { Head, Link, usePage } from '@inertiajs/react';
export default function Welcome() {
    const { auth } = usePage().props;
    return (
        <main className="brand-auth flex min-h-screen items-center justify-center p-6 text-white">
            <Head title="TRUSTINDO AI" />
            <section className="w-full max-w-2xl text-center">
                <img
                    src="/brand/trustindo-logo-v2.jpeg"
                    alt="Trustindo Abadi Makmur"
                    className="brand-logo mx-auto mb-12 w-full max-w-md"
                />
                <p className="text-sm tracking-widest text-[#a7f279]">
                    ENTERPRISE WORKSPACE
                </p>
                <h1 className="mt-5 text-4xl font-semibold md:text-5xl">
                    Ruang kerja, terhubung.
                </h1>
                <p className="mx-auto mt-6 max-w-lg text-blue-100">
                    Kelola pekerjaan, dokumen, dan kolaborasi perusahaan dalam
                    satu tempat bersama TRUSTINDO AI.
                </p>
                <Link
                    href={auth.user ? '/dashboard' : '/login'}
                    prefetch="hover"
                    className="mt-10 inline-block rounded-xl bg-[#a7f279] px-6 py-3 font-semibold text-slate-900"
                >
                    {auth.user ? 'Buka dashboard' : 'Masuk ke workspace'} →
                </Link>
                <p className="mt-12 text-xs text-blue-200">
                    PT Trustindo Abadi Makmur
                </p>
            </section>
        </main>
    );
}

import { Head, Link, usePage } from '@inertiajs/react';
export default function Welcome() {
    const { auth } = usePage().props;
    const workspaceHref = auth.canViewDashboard
        ? '/dashboard'
        : auth.canViewTrucking
          ? '/sales/trucking'
          : auth.canViewTrading
            ? '/sales/trading'
            : auth.canViewQuotations
              ? '/sales/quotations'
              : auth.canViewCustomerPos
                ? '/sales/customer-pos'
                : auth.canViewDeliveryNotes
                  ? '/sales/delivery-notes'
                  : auth.canViewServiceCompletions
                    ? '/sales/service-completions'
                    : auth.canViewPurchaseRequests
                      ? '/accounting/purchase-requests'
                      : auth.canViewPaymentRequests
                        ? '/accounting/payment-requests'
                        : auth.canViewOperationalSchedules
                          ? '/operational/schedules'
                          : auth.canViewEmployees
                            ? '/hr-ga/employees'
                            : auth.canViewSuppliers
                              ? '/purchasing/suppliers'
                              : auth.canViewInternalAudits
                                ? '/qms/internal-audits'
                                : auth.canViewProblemRecords
                                  ? '/qms/problem-records'
                                  : null;
    return (
        <main className="brand-auth flex min-h-screen items-center justify-center p-6 text-foreground">
            <Head title="SIMTRUST" />
            <section className="w-full max-w-2xl text-center">
                <img
                    src="/brand/trustindo-logo-v2.jpeg"
                    alt="Trustindo Abadi Makmur"
                    className="brand-logo mx-auto mb-12 w-full max-w-md"
                />
                <p className="text-sm tracking-widest text-muted-foreground">
                    ENTERPRISE WORKSPACE
                </p>
                <h1 className="mt-5 text-4xl font-semibold md:text-5xl">
                    Ruang kerja, terhubung.
                </h1>
                <p className="mx-auto mt-6 max-w-lg text-muted-foreground">
                    Kelola pekerjaan, dokumen, dan kolaborasi perusahaan dalam
                    satu tempat bersama TRUSTINDO AI.
                </p>
                {auth.user ? (
                    workspaceHref ? (
                        <Link
                            href={workspaceHref}
                            prefetch="hover"
                            className="button-primary mt-10 inline-block rounded-xl px-6 py-3 font-semibold"
                        >
                            Buka workspace →
                        </Link>
                    ) : (
                        <p className="mx-auto mt-10 max-w-lg rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                            Akun Anda belum memiliki akses ke modul kerja.
                            Hubungi Super Admin untuk mengatur hak akses.
                        </p>
                    )
                ) : (
                    <Link
                        href="/login"
                        prefetch="hover"
                        className="button-primary mt-10 inline-block rounded-xl px-6 py-3 font-semibold"
                    >
                        Masuk ke workspace →
                    </Link>
                )}
                <p className="mt-12 text-xs text-muted-foreground">
                    PT Trustindo Abadi Makmur
                </p>
            </section>
        </main>
    );
}

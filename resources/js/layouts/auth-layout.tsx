import { LockKeyhole, ShieldCheck, Sparkles, UsersRound } from 'lucide-react';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const isSecurityVerification =
        title === 'Kode autentikasi' ||
        title === 'Kode pemulihan' ||
        title === 'Konfirmasi kata sandi';
    const useLoginCardLayout =
        title === 'Masuk ke akun Anda' ||
        title === 'Lupa kata sandi' ||
        title === 'Lupa Password?' ||
        title === 'Atur ulang kata sandi' ||
        isSecurityVerification;
    const cardTitle =
        title === 'Masuk ke akun Anda'
            ? 'Masuk'
            : isSecurityVerification
              ? 'Verifikasi dua faktor'
              : title;
    const showCardDescription =
        (title === 'Lupa kata sandi' ||
            title === 'Lupa Password?' ||
            title === 'Atur ulang kata sandi') &&
        description.length > 0;

    if (useLoginCardLayout) {
        return (
            <main className="min-h-svh bg-background pb-10 text-foreground">
                <section className="login-banner relative isolate flex h-[240px] min-h-[220px] justify-center px-4 pt-11 sm:h-[270px] sm:min-h-[270px] sm:pt-[60px]">
                    <div className="relative z-10 flex items-center gap-0.5 self-start text-foreground sm:gap-1">
                        <img
                            src="/brand/trustindo-icon-blue-green.png"
                            alt=""
                            className="-mr-[9px] -ml-[12px] size-16 shrink-0 object-contain [clip-path:inset(1.5%_14.7%_4%_19.3%)] sm:-mr-[11px] sm:-ml-[14px] sm:size-[72px]"
                        />
                        <span className="flex flex-col items-start text-left leading-tight">
                            <b className="block text-[28px] leading-tight font-bold tracking-wide sm:text-[30px]">
                                TRUSTINDO APP
                            </b>
                            <small className="mt-[5px] ml-[5px] block text-sm leading-tight font-medium sm:text-[15px]">
                                PT TRUSTINDO ABADI MAKMUR
                            </small>
                        </span>
                    </div>
                </section>
                <section className="relative mx-auto -mt-[88px] w-full max-w-[680px] px-4 sm:-mt-[104px] sm:px-6">
                    <div className="rounded-xl border border-border bg-card px-6 py-8 text-card-foreground shadow-[0_16px_48px_rgba(0,0,0,.08)] sm:rounded-2xl sm:px-10 sm:py-10 md:px-14">
                        <h1 className="mb-7 text-center text-[32px] leading-tight font-semibold tracking-tight text-foreground sm:mb-9 sm:text-[34px]">
                            {cardTitle}
                        </h1>
                        {showCardDescription && (
                            <p className="-mt-4 mb-7 text-center text-sm text-muted-foreground">
                                {description}
                            </p>
                        )}
                        {children}
                    </div>
                </section>
            </main>
        );
    }

    return (
        <main className="auth-page min-h-svh px-4 py-6 sm:px-8 sm:py-10">
            <div className="auth-frame mx-auto grid min-h-[min(850px,calc(100svh-3rem))] w-full max-w-[1192px] overflow-hidden rounded-[22px] border border-border bg-card text-card-foreground shadow-[0_24px_80px_rgba(0,0,0,.08)] lg:grid-cols-[1fr_1fr]">
                <aside className="auth-brand relative flex min-h-[360px] flex-col overflow-hidden border-b border-border px-8 py-9 text-foreground sm:px-12 sm:py-12 lg:min-h-0 lg:border-r lg:border-b-0 lg:px-16">
                    <div className="auth-orbit auth-orbit-one" />
                    <div className="auth-orbit auth-orbit-two" />
                    <div className="relative z-10 flex min-h-24 items-center gap-4">
                        <img
                            src="/brand/trustindo-icon-blue-green.png"
                            alt=""
                            className="size-20 object-contain"
                        />
                        <div>
                            <p className="text-2xl font-bold tracking-[.12em] sm:text-3xl">
                                TRUSTINDO
                            </p>
                            <p className="mt-1 text-xs font-medium tracking-[.2em] text-muted-foreground sm:text-sm">
                                ABADI MAKMUR
                            </p>
                        </div>
                    </div>
                    <div
                        className={`relative z-10 max-w-[460px] ${isSecurityVerification ? 'mt-8 sm:mt-10' : 'mt-12 lg:mt-14'}`}
                    >
                        {!isSecurityVerification && (
                            <>
                                <p className="mb-4 flex items-center gap-3 text-xs font-semibold tracking-[.28em] text-muted-foreground">
                                    <span className="h-[2px] w-8 rounded bg-primary" />{' '}
                                    TRUSTINDO AI
                                </p>
                                <h2 className="text-4xl leading-[1.08] font-bold tracking-tight sm:text-5xl">
                                    Enterprise AI{' '}
                                    <span className="block text-primary">
                                        Workspace
                                    </span>
                                </h2>
                            </>
                        )}
                        <p
                            className={`${isSecurityVerification ? '' : 'mt-6 '}max-w-[410px] text-sm leading-6 text-muted-foreground sm:text-base`}
                        >
                            Satu platform internal untuk meningkatkan efisiensi
                            kerja, memperkuat kolaborasi antar departemen, dan
                            memanfaatkan AI dalam mendukung pertumbuhan
                            perusahaan.
                        </p>
                        <div className="mt-8 space-y-5 sm:mt-9">
                            {[
                                {
                                    Icon: ShieldCheck,
                                    title: 'Keamanan akses internal',
                                    copy: 'Data perusahaan terlindungi dengan baik',
                                },
                                {
                                    Icon: UsersRound,
                                    title: 'Kolaborasi antar departemen',
                                    copy: 'Semua tim terhubung dalam satu platform',
                                },
                                {
                                    Icon: Sparkles,
                                    title: 'Dukungan AI untuk produktivitas',
                                    copy: 'Permudah pekerjaan, percepat hasil',
                                },
                            ].map(({ Icon, title: itemTitle, copy }) => (
                                <div
                                    className="flex items-center gap-4"
                                    key={itemTitle}
                                >
                                    <span className="flex size-[54px] shrink-0 items-center justify-center rounded-2xl bg-muted text-primary">
                                        <Icon size={23} />
                                    </span>
                                    <span>
                                        <b className="block text-sm">
                                            {itemTitle}
                                        </b>
                                        <small className="mt-1 block text-xs text-muted-foreground">
                                            {copy}
                                        </small>
                                    </span>
                                </div>
                            ))}
                        </div>
                    </div>
                </aside>
                <section className="flex items-center justify-center px-6 py-10 sm:px-12 lg:px-14 xl:px-[58px]">
                    <div className="w-full max-w-[420px]">
                        {!isSecurityVerification && (
                            <div className="mb-7 flex flex-col items-center">
                                <img
                                    src="/brand/trustindo-icon-blue-green.png"
                                    alt=""
                                    className="mb-2 size-12 object-contain"
                                />
                                <span className="text-xs font-semibold tracking-[.2em] text-muted-foreground">
                                    TRUSTINDO AI
                                </span>
                            </div>
                        )}
                        <h1 className="text-center text-3xl font-bold tracking-tight text-foreground">
                            {title}
                        </h1>
                        <p className="mx-auto mt-3 max-w-sm text-center text-sm leading-6 text-muted-foreground">
                            {description}
                        </p>
                        <div className="mt-8">{children}</div>
                        <div className="mt-8 border-t border-divider pt-6 text-center text-xs leading-5 text-muted-foreground">
                            <p className="inline-flex items-center justify-center gap-2">
                                <LockKeyhole size={15} /> Akses ini khusus untuk
                                karyawan PT Trustindo Abadi Makmur.
                            </p>
                            <p className="mt-2">
                                Jika mengalami kendala, silakan hubungi Super
                                Admin.
                            </p>
                        </div>
                    </div>
                </section>
            </div>
        </main>
    );
}

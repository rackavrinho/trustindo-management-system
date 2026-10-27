import { Link, router, usePage } from '@inertiajs/react';

import { useState } from 'react';
import { useAppearance } from '@/hooks/use-appearance';
import {
    Activity,
    ArrowUpRight,
    Building2,
    ChevronDown,
    ClipboardList,
    FileText,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    PanelLeftClose,
    Sparkles,
    Sun,
    Users,
    X,
} from 'lucide-react';

import { Button } from '@/components/ui/button';
const navigation = [
    { href: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
    { href: '/perusahaan/profil', label: 'Profil Perusahaan', icon: Building2 },
    { href: '/dokumen/template', label: 'Template Dokumen', icon: FileText },
    { href: '/ai', label: 'AI Manager', icon: Sparkles },
];
export default function AppLayout({
    children,
}: {
    children: React.ReactNode;
    breadcrumbs?: unknown[];
}) {
    const { auth, flash } = usePage().props;
    const user = auth.user;
    const pathname = usePage().url;

    const { resolvedAppearance: resolvedTheme, updateAppearance: setTheme } =
        useAppearance();
    const [open, setOpen] = useState(false);
    const current =
        navigation.find((n) => pathname.startsWith(n.href))?.label ??
        (pathname.startsWith('/settings/users')
            ? 'Manajemen Pengguna'
            : pathname.startsWith('/settings/audit-logs')
              ? 'Audit Log'
              : 'Pengaturan');
    return (
        <div className="min-h-screen">
            {open && (
                <button
                    aria-label="Tutup navigasi"
                    className="fixed inset-0 z-40 bg-black/40 lg:hidden"
                    onClick={() => setOpen(false)}
                />
            )}
            <aside
                className={`brand-sidebar fixed inset-y-0 left-0 z-50 flex w-[248px] flex-col text-[#c2cbe5] transition-transform lg:translate-x-0 ${open ? 'translate-x-0' : '-translate-x-full'}`}
            >
                <Link
                    href="/dashboard"
                    aria-label="TRUSTINDO AI — Dashboard"
                    className="block px-4 pt-6 pb-5"
                >
                    <img
                        src="/brand/trustindo-logo-v2.jpeg"
                        alt="Trustindo Abadi Makmur"
                        width={521}
                        height={94}
                        className="brand-logo w-full"
                    />
                    <span className="mt-3 flex items-center justify-between px-1 text-[9px] tracking-[1.8px] text-[#b9c5ed]">
                        ENTERPRISE WORKSPACE
                        <span className="rounded-full bg-[#a7f279]/15 px-2 py-0.5 font-semibold tracking-normal text-[#b4f68a]">
                            AI
                        </span>
                    </span>
                </Link>
                <div className="mx-5 mb-7 rounded-lg border border-white/10 bg-white/[.035] p-3">
                    <div className="flex items-center gap-2.5 text-xs font-semibold text-white">
                        <Building2 size={17} className="text-[#8ea4bf]" />
                        PT Trustindo Abadi Makmur
                    </div>
                    <div className="mt-2 flex items-center gap-1.5 pl-7 text-[10px] text-[#93a2b6]">
                        <span className="size-1.5 rounded-full bg-[#8bec60]" />
                        Ruang kerja perusahaan
                    </div>
                </div>
                <nav
                    aria-label="Navigasi utama"
                    className="flex-1 overflow-y-auto px-3"
                >
                    <p className="mb-3 px-4 text-[9px] font-semibold tracking-[1.7px] text-[#91a0c5]">
                        MENU UTAMA
                    </p>
                    {navigation.map((item) => (
                        <Link
                            onClick={() => setOpen(false)}
                            key={item.href}
                            href={item.href}
                            className={`mb-1 flex items-center gap-3 rounded-lg px-4 py-3 text-[12px] transition-colors ${pathname.startsWith(item.href) ? 'brand-active font-semibold text-white' : 'hover:bg-white/5 hover:text-white'}`}
                        >
                            <item.icon size={17} />
                            {item.label}
                            {item.href === '/ai' && (
                                <span className="ml-auto rounded bg-white/10 px-1.5 py-0.5 text-[8px]">
                                    BETA
                                </span>
                            )}
                        </Link>
                    ))}
                    <p className="mt-7 mb-3 px-4 text-[9px] font-semibold tracking-[1.7px] text-[#91a0c5]">
                        DEPARTEMEN
                    </p>
                    {[
                        'Sales & Marketing',
                        'Purchasing',
                        'Operasional',
                        'HR & GA',
                        'Accounting',
                        'QMS',
                    ].map((name, i) => (
                        <div
                            key={name}
                            className="flex items-center gap-3 px-4 py-2.5 text-[11px] text-[#b0bbd7]"
                        >
                            <span
                                className={`size-1.5 rounded-full ${['bg-blue-400', 'bg-amber-400', 'bg-violet-400', 'bg-pink-400', 'bg-emerald-400', 'bg-sky-400'][i]}`}
                            />
                            {name}
                            <span className="ml-auto text-[8px] text-[#91a0c5]">
                                SEGERA
                            </span>
                        </div>
                    ))}
                    {(auth.canManageUsers ||
                        auth.canViewAudit ||
                        auth.canViewSettings) && (
                        <>
                            <p className="mt-7 mb-3 px-4 text-[9px] font-semibold tracking-[1.7px] text-[#91a0c5]">
                                ADMINISTRASI
                            </p>
                            {auth.canManageUsers && (
                                <Link
                                    href="/settings/users"
                                    onClick={() => setOpen(false)}
                                    className={`flex items-center gap-3 rounded-lg px-4 py-3 text-xs ${pathname.includes('/settings/users') ? 'bg-white/10 text-white' : 'hover:bg-white/5'}`}
                                >
                                    <Users size={17} />
                                    Manajemen Pengguna
                                </Link>
                            )}
                            {auth.canViewAudit && (
                                <Link
                                    href="/settings/audit-logs"
                                    onClick={() => setOpen(false)}
                                    className="flex items-center gap-3 rounded-lg px-4 py-3 text-xs hover:bg-white/5"
                                >
                                    <ClipboardList size={17} />
                                    Audit Log
                                </Link>
                            )}
                            {auth.canViewSettings && (
                                <Link
                                    href="/settings/system"
                                    onClick={() => setOpen(false)}
                                    className="block px-4 py-3 text-xs"
                                >
                                    Pengaturan Sistem
                                </Link>
                            )}
                        </>
                    )}
                </nav>
                <div className="m-4 rounded-xl border border-[#384783] bg-[#202f63] p-4">
                    <div className="flex items-center gap-2 text-xs font-semibold text-[#b4f68a]">
                        <Sparkles size={15} />
                        Bekerja lebih cerdas
                    </div>
                    <p className="mt-2 text-[10px] leading-relaxed text-[#b5bfdb]">
                        Fondasi AI untuk membantu setiap departemen Anda.
                    </p>
                    <Link
                        href="/ai"
                        className="mt-3 flex items-center gap-1 text-[10px] font-semibold text-[#b4f68a]"
                    >
                        Jelajahi AI Manager <ArrowUpRight size={12} />
                    </Link>
                </div>
                <div className="flex items-center gap-2 border-t border-white/10 px-6 py-4 text-[10px] text-[#9ba9cb]">
                    <Activity size={12} />
                    MVP · Pengembangan lokal
                    <span className="ml-auto">v0.1</span>
                </div>
            </aside>
            <div className="lg:ml-[248px]">
                <header className="sticky top-0 z-30 flex h-[72px] items-center justify-between border-b border-border bg-surface px-5 md:px-8">
                    <div className="flex items-center gap-3">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="lg:hidden"
                            onClick={() => setOpen(!open)}
                            aria-label="Buka navigasi"
                        >
                            {open ? <X /> : <Menu />}
                        </Button>
                        <PanelLeftClose
                            size={17}
                            className="hidden text-muted-foreground lg:block"
                        />
                        <span className="hidden text-xs text-muted-foreground sm:inline">
                            Workspace
                        </span>
                        <span className="text-xs text-muted-foreground">/</span>
                        <span className="text-xs font-medium">{current}</span>
                    </div>
                    <div className="flex items-center gap-4">
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Ganti tema"
                            onClick={() =>
                                setTheme(
                                    resolvedTheme === 'dark' ? 'light' : 'dark',
                                )
                            }
                        >
                            <Sun className="hidden dark:block" />
                            <Moon className="dark:hidden" />
                        </Button>
                        <div className="hidden h-7 w-px bg-border sm:block" />
                        <div className="flex items-center gap-2.5">
                            <span className="flex size-9 items-center justify-center rounded-full bg-[#edf0ff] text-xs font-bold text-[#3345cd]">
                                {user.name
                                    .split(' ')
                                    .slice(0, 2)
                                    .map((n) => n[0])
                                    .join('')}
                            </span>
                            <div className="hidden sm:block">
                                <Link
                                    href="/settings/profile"
                                    className="text-[10px] text-primary"
                                >
                                    Akun saya
                                </Link>
                                <div className="text-[11px] font-semibold">
                                    {user.name}
                                </div>
                                <div className="mt-0.5 text-[10px] text-muted-foreground">
                                    {auth.roleLabel || 'Pengguna'}
                                </div>
                            </div>
                            <ChevronDown
                                size={12}
                                className="hidden text-muted-foreground sm:block"
                            />
                        </div>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Keluar"
                            onClick={() => router.post('/logout')}
                        >
                            <LogOut />
                        </Button>
                    </div>
                </header>
                <main className="mx-auto max-w-[1600px] p-5 md:p-8">
                    {flash?.status && (
                        <p
                            role="status"
                            className="mb-4 rounded-lg bg-green-100 p-3 text-green-900"
                        >
                            {flash.status}
                        </p>
                    )}
                    {flash?.warning && (
                        <p
                            role="alert"
                            className="mb-4 rounded-lg bg-amber-100 p-3 text-amber-900"
                        >
                            {flash.warning}
                        </p>
                    )}
                    {children}
                </main>
                <footer className="mx-5 flex flex-wrap justify-between gap-2 border-t border-border py-5 text-[10px] text-muted-foreground md:mx-8">
                    <span>
                        © {new Date().getFullYear()} PT Trustindo Abadi Makmur
                    </span>
                    <span>TRUSTINDO AI · Ruang kerja, terhubung.</span>
                </footer>
            </div>
        </div>
    );
}

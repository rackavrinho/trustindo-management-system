import { Link, usePage } from '@inertiajs/react';
import {
    ArrowLeftRight,
    BriefcaseBusiness,
    BrainCircuit,
    Calculator,
    ChevronDown,
    ChevronRight,
    ClipboardList,
    FileText,
    FolderOpen,
    HandCoins,
    LayoutDashboard,
    List,
    Package,
    ReceiptText,
    Settings,
    ShieldCheck,
    Truck,
    UsersRound,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { GlobalSearch } from '@/components/global-search';
import { NestedSidebarNav } from '@/components/nested-sidebar-nav';
import type { NestedSidebarItem } from '@/components/nested-sidebar-nav';
import { SettingsOverview } from '@/components/settings-overview';
import { ThemeToggle } from '@/components/theme-toggle';
import { UserProfileDropdown } from '@/components/user-profile-dropdown';
import {
    getSettingsNavigation,
    isSettingsCategoryPath,
} from '@/lib/settings-navigation';
import { getPageBreadcrumbs } from '@/lib/page-breadcrumbs';
import type { Auth } from '@/types/auth';

const navigation = [
    { href: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
    { href: '/ai', label: 'AI Manager', icon: BrainCircuit },
];
const departments = [
    { label: 'Sales & Marketing', icon: BriefcaseBusiness },
    { label: 'Purchasing', icon: Package },
    { label: 'Operasional', icon: Truck },
    { label: 'HR & GA', icon: UsersRound },
    { label: 'Accounting', icon: Calculator },
    { label: 'QMS', icon: ShieldCheck },
];
const salesNavigation: NestedSidebarItem = {
    id: 'sales-marketing',
    label: 'Sales & Marketing',
    icon: BriefcaseBusiness,
    children: [
        {
            id: 'data-penawaran',
            label: 'Data & Penawaran',
            icon: FolderOpen,
            children: [
                {
                    id: 'customer',
                    label: 'Customer',
                    icon: UsersRound,
                    href: '/sales/customers',
                },
                {
                    id: 'kalkulator',
                    label: 'Kalkulator',
                    icon: Calculator,
                    children: [
                        {
                            id: 'trucking',
                            label: 'Trucking',
                            icon: Truck,
                            status: 'Belum tersedia',
                        },
                        {
                            id: 'trading',
                            label: 'Trading',
                            icon: ArrowLeftRight,
                            status: 'Belum tersedia',
                        },
                    ],
                },
                {
                    id: 'quotation',
                    label: 'Quotation',
                    icon: FileText,
                    status: 'Belum tersedia',
                },
            ],
        },
        {
            id: 'penjualan-penagihan',
            label: 'Penjualan & Penagihan',
            icon: HandCoins,
            children: [
                {
                    id: 'po-customer',
                    label: 'PO Customer',
                    icon: ClipboardList,
                    status: 'Belum tersedia',
                },
                {
                    id: 'surat-jalan',
                    label: 'Surat Jalan',
                    icon: Truck,
                    status: 'Belum tersedia',
                },
                {
                    id: 'invoice-customer',
                    label: 'Invoice Customer',
                    icon: ReceiptText,
                    status: 'Belum tersedia',
                },
            ],
        },
    ],
};

function matchesRoute(pathname: string, route: string) {
    return pathname === route || pathname.startsWith(`${route}/`);
}

export default function AppLayout({
    children,
}: {
    children: React.ReactNode;
    breadcrumbs?: unknown[];
}) {
    const page = usePage<{
        auth: Auth;
        flash: { status?: string; warning?: string };
        employee?: { name?: string };
        template?: { name?: string };
        log?: { action?: string };
        customer?: { name?: string };
    }>();
    const { auth, flash } = page.props;
    const pageUrl = page.url;
    const [pathname, query = ''] = pageUrl.split('?');
    const isSettingsOverview =
        pathname === '/dashboard' &&
        new URLSearchParams(query).get('panel') === 'settings';
    const isSettingsRoute =
        isSettingsOverview ||
        isSettingsCategoryPath(pathname) ||
        [
            '/settings/profile',
            '/settings/security',
            '/settings/appearance',
        ].some((route) => matchesRoute(pathname, route));
    const [open, setOpen] = useState(false);
    const [isSidebarCollapsed, setIsSidebarCollapsed] = useState(false);
    const [expandedMenus, setExpandedMenus] = useState({
        settings: isSettingsRoute,
    });
    useEffect(
        () =>
            setExpandedMenus((menus) => ({
                ...menus,
                settings: isSettingsRoute,
            })),
        [pathname, isSettingsRoute],
    );
    const settingsExpanded = expandedMenus.settings;
    const settingsLinks = getSettingsNavigation(auth, pathname);
    const breadcrumbs = getPageBreadcrumbs(pathname, query, page.props);
    return (
        <div className="min-h-svh min-w-0 bg-background text-foreground transition-colors duration-150">
            {open && (
                <button
                    aria-label="Tutup navigasi"
                    className="fixed inset-0 z-40 bg-slate-950/50 lg:hidden"
                    onClick={() => setOpen(false)}
                />
            )}
            <aside
                className={`brand-sidebar fixed inset-y-0 left-0 z-50 flex w-[246px] flex-col text-[#cbd5e1] transition-[width,transform] duration-200 ease-in-out lg:translate-x-0 ${isSidebarCollapsed ? 'lg:w-[76px]' : 'lg:w-[246px]'} ${open ? 'translate-x-0' : '-translate-x-full'}`}
            >
                <Link
                    href="/perusahaan/profil"
                    prefetch="hover"
                    aria-label="Profil Perusahaan — Trustindo Abadi Makmur"
                    title={
                        isSidebarCollapsed
                            ? 'Profil Perusahaan — Trustindo Abadi Makmur'
                            : undefined
                    }
                    onClick={() => setOpen(false)}
                    className={`mx-3 mt-4 mb-5 flex items-center gap-3 rounded-xl border border-white/10 bg-white/[.045] px-3 py-3 transition-colors hover:bg-white/[.075] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#7e9aff] ${isSidebarCollapsed ? 'lg:justify-center lg:px-1' : ''}`}
                >
                    <img
                        src="/brand/trustindo-icon-blue-green.png"
                        alt=""
                        className="size-10 shrink-0 object-contain"
                    />
                    <span
                        className={`min-w-0 flex-1 ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                    >
                        <b className="block truncate text-[13px] text-white">
                            Trustindo Abadi Makmur
                        </b>
                        <small className="text-[13px] text-[#94a3c4]">
                            Internal Workspace
                        </small>
                    </span>
                    {!isSidebarCollapsed && <ChevronRight size={14} />}
                </Link>
                <nav
                    aria-label="Navigasi utama"
                    className={`flex-1 overflow-y-auto ${isSidebarCollapsed ? 'px-3 lg:px-2' : 'px-3'}`}
                >
                    <p
                        className={`sidebar-section-label mb-2 px-3 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                    >
                        UTAMA
                    </p>
                    {navigation.map((item) => (
                        <Link
                            key={item.href}
                            href={item.href}
                            prefetch="hover"
                            aria-current={
                                pathname === item.href && !isSettingsOverview
                                    ? 'page'
                                    : undefined
                            }
                            aria-label={item.label}
                            onClick={() => {
                                setOpen(false);
                            }}
                            title={isSidebarCollapsed ? item.label : undefined}
                            className={`type-sidebar-menu mb-1 flex items-center gap-3 rounded-lg px-3 py-3 transition-colors ${isSidebarCollapsed ? 'lg:justify-center lg:px-0' : ''} ${pathname === item.href && !isSettingsOverview ? 'sidebar-parent-active font-semibold' : 'sidebar-parent-inactive'}`}
                        >
                            <item.icon
                                size={item.href === '/ai' ? 19 : 17}
                                strokeWidth={2}
                            />
                            <span
                                className={
                                    isSidebarCollapsed ? 'lg:hidden' : ''
                                }
                            >
                                {item.label}
                            </span>
                        </Link>
                    ))}
                    <p
                        className={`sidebar-section-label mt-7 mb-2 px-3 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                    >
                        DEPARTEMEN
                    </p>
                    {departments.map(({ label, icon: Icon }) =>
                        label === 'Sales & Marketing' ? (
                            <NestedSidebarNav
                                key={label}
                                item={salesNavigation}
                                collapsed={isSidebarCollapsed}
                                onNavigate={() => setOpen(false)}
                            />
                        ) : (
                            <button
                                key={label}
                                type="button"
                                disabled
                                aria-disabled="true"
                                title={
                                    isSidebarCollapsed
                                        ? label
                                        : 'Halaman departemen belum tersedia'
                                }
                                aria-label={label}
                                className={`type-sidebar-menu sidebar-item-disabled mb-1 flex w-full cursor-not-allowed items-center gap-3 rounded-lg px-3 py-[10px] text-left ${isSidebarCollapsed ? 'lg:justify-center lg:px-0' : ''}`}
                            >
                                <Icon
                                    size={16}
                                    strokeWidth={1.8}
                                    className="sidebar-icon-muted"
                                />
                                <span
                                    className={`flex-1 ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                                >
                                    {label}
                                </span>
                                <span
                                    className={`sidebar-section-label text-[11px] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                                >
                                    SEGERA
                                </span>
                                <ChevronRight
                                    size={14}
                                    className={`sidebar-icon-muted ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                                />
                            </button>
                        ),
                    )}
                    <p
                        className={`sidebar-section-label sidebar-divider mt-6 mb-2 border-t px-3 pt-5 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                    >
                        ADMINISTRASI
                    </p>
                    <div
                        className={`type-sidebar-menu flex w-full items-center rounded-lg transition-colors ${isSidebarCollapsed ? 'lg:justify-center' : ''} ${isSettingsRoute ? 'sidebar-parent-active font-semibold' : 'sidebar-parent-inactive'}`}
                    >
                        <Link
                            href="/dashboard?panel=settings"
                            prefetch="hover"
                            aria-current={
                                isSettingsOverview ? 'page' : undefined
                            }
                            onClick={() => setOpen(false)}
                            aria-label="Settings"
                            title={isSidebarCollapsed ? 'Settings' : undefined}
                            className={`flex min-w-0 flex-1 items-center gap-3 rounded-l-lg px-3 py-3 ${isSidebarCollapsed ? 'lg:h-8 lg:w-8 lg:flex-none lg:justify-center lg:gap-0 lg:p-0' : ''}`}
                        >
                            <Settings size={16} />
                            <span
                                className={
                                    isSidebarCollapsed ? 'lg:hidden' : 'flex-1'
                                }
                            >
                                Settings
                            </span>
                        </Link>
                        <button
                            type="button"
                            aria-label={
                                settingsExpanded
                                    ? 'Tutup submenu Settings'
                                    : 'Buka submenu Settings'
                            }
                            aria-expanded={settingsExpanded}
                            aria-controls="settings-submenu"
                            onClick={() => {
                                setExpandedMenus((menus) => ({
                                    ...menus,
                                    settings: !menus.settings,
                                }));
                            }}
                            className={`flex size-10 shrink-0 items-center justify-center rounded-r-lg transition-colors hover:bg-white/10 ${isSidebarCollapsed ? 'lg:size-6' : ''}`}
                        >
                            <ChevronDown
                                size={14}
                                className={`transition-transform ${settingsExpanded ? 'rotate-180' : ''}`}
                            />
                        </button>
                    </div>
                    {settingsExpanded && (
                        <div
                            id="settings-submenu"
                            className={`sidebar-divider mt-1 space-y-1 border-l pl-2 ${isSidebarCollapsed ? 'ml-4 lg:ml-0 lg:border-l-0 lg:pl-0' : 'ml-4'}`}
                        >
                            {settingsLinks.map((item) => {
                                const Icon = item.icon;
                                const className = `type-sidebar-submenu sidebar-subnav-${item.active ? 'active' : 'inactive'} flex min-w-0 items-center gap-2.5 rounded-md px-2.5 py-2 transition-colors ${isSidebarCollapsed ? 'lg:mx-auto lg:size-10 lg:justify-center lg:gap-0 lg:p-0' : ''} ${item.active ? 'font-semibold' : ''}`;
                                const content = (
                                    <>
                                        <Icon
                                            className="shrink-0"
                                            size={16}
                                            strokeWidth={1.8}
                                        />
                                        <span
                                            className={`min-w-0 flex-1 truncate ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                                        >
                                            {item.title}
                                        </span>
                                        {!item.href && (
                                            <span
                                                className={`shrink-0 text-[10px] text-[#91a3bf] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                                            >
                                                {item.status?.startsWith(
                                                    'Belum tersedia',
                                                )
                                                    ? 'Belum tersedia'
                                                    : 'Terbatas'}
                                            </span>
                                        )}
                                    </>
                                );

                                return item.href ? (
                                    <Link
                                        key={item.id}
                                        href={item.href}
                                        prefetch="hover"
                                        aria-current={
                                            item.active ? 'page' : undefined
                                        }
                                        aria-label={item.title}
                                        title={
                                            isSidebarCollapsed
                                                ? item.title
                                                : undefined
                                        }
                                        onClick={() => setOpen(false)}
                                        className={className}
                                    >
                                        {content}
                                    </Link>
                                ) : (
                                    <div
                                        key={item.id}
                                        aria-disabled="true"
                                        aria-label={`${item.title}: ${item.status}`}
                                        title={
                                            isSidebarCollapsed
                                                ? `${item.title}: ${item.status}`
                                                : item.status
                                        }
                                        className={`${className} cursor-not-allowed opacity-80`}
                                    >
                                        {content}
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </nav>
                <div className="sidebar-divider mt-auto border-t px-3 py-3">
                    <UserProfileDropdown
                        location="sidebar"
                        user={auth.user}
                        roleLabel={auth.roleLabel}
                        collapsed={isSidebarCollapsed}
                    />
                </div>
            </aside>
            <div
                className={`min-w-0 transition-[margin] duration-200 ease-in-out ${isSidebarCollapsed ? 'lg:ml-[76px]' : 'lg:ml-[246px]'}`}
            >
                <header className="sticky top-0 z-30 flex h-16 min-w-0 items-center justify-between gap-3 border-b border-border bg-card px-4 text-card-foreground sm:px-7">
                    <div className="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                        <button
                            className="rounded-md p-2 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground lg:hidden"
                            onClick={() => setOpen(!open)}
                            aria-label={
                                open ? 'Tutup navigasi' : 'Buka navigasi'
                            }
                        >
                            <List size={20} strokeWidth={2} />
                        </button>
                        <button
                            type="button"
                            onClick={() =>
                                setIsSidebarCollapsed((collapsed) => !collapsed)
                            }
                            aria-label={
                                isSidebarCollapsed
                                    ? 'Perluas sidebar'
                                    : 'Ciutkan sidebar'
                            }
                            aria-pressed={isSidebarCollapsed}
                            title={
                                isSidebarCollapsed
                                    ? 'Perluas sidebar'
                                    : 'Ciutkan sidebar'
                            }
                            className="hidden rounded-md p-2 text-muted-foreground transition-colors hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary lg:flex"
                        >
                            <List size={20} strokeWidth={2} />
                        </button>
                    </div>
                    <GlobalSearch auth={auth} />
                    <div className="flex shrink-0 items-center gap-2 sm:gap-4">
                        <ThemeToggle />
                        <span className="type-header hidden items-center gap-2 rounded-full border border-border bg-muted px-3 py-1.5 text-muted-foreground sm:flex">
                            <span className="size-1.5 rounded-full bg-emerald-400" />
                            LIVE
                        </span>
                        <UserProfileDropdown
                            location="header"
                            user={auth.user}
                            roleLabel={auth.roleLabel}
                        />
                    </div>
                </header>
                <main className="min-h-[calc(100svh-7.5rem)] w-full min-w-0 px-4 py-5 sm:px-6 sm:py-6 xl:px-7 xl:py-7">
                    <div className="mb-2 min-w-0">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                    </div>
                    {isSettingsOverview ? (
                        <SettingsOverview auth={auth} />
                    ) : (
                        <>
                            {flash?.status && (
                                <p
                                    role="status"
                                    className="status-success status-success-bg mb-4 rounded-lg p-3 text-sm"
                                >
                                    {flash.status}
                                </p>
                            )}
                            {flash?.warning && (
                                <p
                                    role="alert"
                                    className="status-warning status-warning-bg mb-4 rounded-lg p-3 text-sm"
                                >
                                    {flash.warning}
                                </p>
                            )}
                            {children}
                        </>
                    )}
                </main>
                <footer className="flex min-w-0 flex-wrap justify-between gap-x-4 gap-y-2 border-t border-divider px-4 py-4 text-xs text-muted-foreground sm:px-6 xl:px-7">
                    <span>
                        © {new Date().getFullYear()} PT Trustindo Abadi Makmur
                    </span>
                </footer>
            </div>
        </div>
    );
}

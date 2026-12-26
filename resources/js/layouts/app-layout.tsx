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
const qmsNavigation: NestedSidebarItem = {
    id: 'qms',
    label: 'QMS',
    icon: ShieldCheck,
    children: [
        {
            id: 'qms-problem-records',
            label: 'Problem Record',
            icon: ClipboardList,
            href: '/qms/problem-records',
        },
        {
            id: 'qms-internal-audits',
            label: 'Internal Audit',
            icon: ClipboardList,
            href: '/qms/internal-audits',
        },
    ],
};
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
                    id: 'trucking',
                    label: 'Kalkulator Trucking',
                    icon: Truck,
                    href: '/sales/trucking',
                },
                {
                    id: 'trading',
                    label: 'Kalkulator Trading',
                    icon: ArrowLeftRight,
                    href: '/sales/trading',
                },
                {
                    id: 'quotation',
                    label: 'Quotation',
                    icon: FileText,
                    href: '/sales/quotations',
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
                    href: '/sales/customer-pos',
                },
                {
                    id: 'surat-jalan',
                    label: 'Surat Jalan',
                    icon: Truck,
                    href: '/sales/delivery-notes',
                },
                {
                    id: 'service-completion',
                    label: 'Penyelesaian Jasa',
                    icon: ClipboardList,
                    href: '/sales/service-completions',
                },
                {
                    id: 'invoice-customer',
                    label: 'Invoice Customer',
                    icon: ReceiptText,
                    href: '/sales/customer-invoices',
                },
            ],
        },
    ],
};
const accountingNavigation: NestedSidebarItem = {
    id: 'accounting',
    label: 'Accounting',
    icon: Calculator,
    children: [
        {
            id: 'permintaan-pembayaran',
            label: 'Permintaan & Pembayaran',
            icon: HandCoins,
            children: [
                {
                    id: 'purchase-request',
                    label: 'Purchase Request',
                    icon: ClipboardList,
                    href: '/accounting/purchase-requests',
                },
                {
                    id: 'purchase-request-review',
                    label: 'Review Purchase Request',
                    icon: ClipboardList,
                    href: '/accounting/purchase-requests/review',
                },
                {
                    id: 'payment-request',
                    label: 'Payment Request',
                    icon: HandCoins,
                    href: '/accounting/payment-requests',
                },
            ],
        },
        {
            id: 'keuangan-rekonsiliasi',
            label: 'Keuangan & Rekonsiliasi',
            icon: FolderOpen,
            children: [
                {
                    id: 'rekening',
                    label: 'Rekening',
                    icon: BriefcaseBusiness,
                    href: '/accounting/accounts',
                },
                {
                    id: 'invoice-customer-accounting',
                    label: 'Invoice Customer',
                    icon: ReceiptText,
                    href: '/accounting/customer-invoices',
                },
                {
                    id: 'invoice-vendor',
                    label: 'Invoice Vendor',
                    icon: FileText,
                    href: '/accounting/vendor-invoices',
                },
                {
                    id: 'reconciliation',
                    label: 'Rekonsiliasi',
                    icon: ArrowLeftRight,
                    href: '/accounting/reconciliation',
                },
            ],
        },
    ],
};
const operationalNavigation: NestedSidebarItem = {
    id: 'operational',
    label: 'Operasional',
    icon: Truck,
    children: [
        {
            id: 'armada-penjadwalan',
            label: 'Armada & Penjadwalan',
            icon: FolderOpen,
            children: [
                {
                    id: 'fleet-units',
                    label: 'Unit',
                    icon: Truck,
                    href: '/operational/fleet-units',
                },
                {
                    id: 'operational-schedules',
                    label: 'Schedule',
                    icon: ClipboardList,
                    href: '/operational/schedules',
                },
                {
                    id: 'operational-reconciliations',
                    label: 'Rekonsil Operasional',
                    icon: ClipboardList,
                    href: '/operational/reconciliations',
                },
                {
                    id: 'fleet-monitoring',
                    label: 'Monitoring Armada',
                    icon: Truck,
                    href: '/operational/fleet-monitoring',
                },
            ],
        },
    ],
};
const hrgaNavigation: NestedSidebarItem = {
    id: 'hr-ga',
    label: 'HR & GA',
    icon: UsersRound,
    children: [
        {
            id: 'hrga-administrasi',
            label: 'Administrasi',
            icon: FolderOpen,
            children: [
                {
                    id: 'hrga-employees',
                    label: 'Karyawan',
                    icon: UsersRound,
                    href: '/hr-ga/employees',
                },
                {
                    id: 'hrga-attendance',
                    label: 'Presensi Karyawan',
                    icon: ClipboardList,
                    href: '/hr-ga/attendance',
                },
                {
                    id: 'hrga-leave',
                    label: 'Cuti',
                    icon: ClipboardList,
                    href: '/hr-ga/leave',
                },
            ],
        },
        {
            id: 'hrga-development',
            label: 'Pengembangan SDM',
            icon: BriefcaseBusiness,
            children: [
                {
                    id: 'hrga-training',
                    label: 'Training Karyawan',
                    icon: ClipboardList,
                    status: 'Belum tersedia',
                },
                {
                    id: 'hrga-medical',
                    label: 'Medical',
                    icon: ShieldCheck,
                    status: 'Belum tersedia',
                },
            ],
        },
        {
            id: 'hrga-general-affairs',
            label: 'General Affairs',
            icon: Package,
            children: [
                {
                    id: 'hrga-assets',
                    label: 'Barang Perusahaan',
                    icon: Package,
                    href: '/hr-ga/company-assets',
                },
            ],
        },
    ],
};
const purchasingNavigation: NestedSidebarItem = {
    id: 'purchasing',
    label: 'Purchasing',
    icon: Package,
    children: [
        {
            id: 'vendor-penawaran',
            label: 'Vendor & Penawaran',
            icon: FolderOpen,
            children: [
                {
                    id: 'supplier-vendor',
                    label: 'Supplier & Vendor',
                    icon: UsersRound,
                    href: '/purchasing/suppliers',
                },
                {
                    id: 'quotation-vendor',
                    label: 'Quotation Vendor',
                    icon: FileText,
                    href: '/purchasing/vendor-quotations',
                },
            ],
        },
        {
            id: 'proses-pembelian',
            label: 'Proses Pembelian',
            icon: ClipboardList,
            children: [
                {
                    id: 'approved-purchase-requests',
                    label: 'Purchase Request Disetujui',
                    icon: ClipboardList,
                    href: '/purchasing/approved-purchase-requests',
                },
                {
                    id: 'purchase-order',
                    label: 'Purchase Order (PO)',
                    icon: ClipboardList,
                    href: '/purchasing/vendor-purchase-orders',
                },
                {
                    id: 'goods-receipt',
                    label: 'Penerimaan Barang',
                    icon: ClipboardList,
                    href: '/purchasing/goods-receipts',
                },
                {
                    id: 'purchasing-vendor-invoice',
                    label: 'Invoice Vendor',
                    icon: ReceiptText,
                    href: '/purchasing/vendor-invoices',
                },
            ],
        },
    ],
};

function filterPurchasingNavigation(
    item: NestedSidebarItem,
    auth: Auth,
): NestedSidebarItem | null {
    if (item.id === 'supplier-vendor' && !auth.canViewSuppliers) return null;
    if (item.id === 'quotation-vendor' && !auth.canViewVendorQuotations)
        return null;
    if (
        item.id === 'approved-purchase-requests' &&
        !auth.canViewApprovedPurchaseRequests
    )
        return null;
    if (item.id === 'purchase-order' && !auth.canViewVendorPurchaseOrders)
        return null;
    if (item.id === 'goods-receipt' && !auth.canViewGoodsReceipts) return null;
    if (
        item.id === 'purchasing-vendor-invoice' &&
        !auth.canViewPurchasingVendorInvoices
    )
        return null;
    if (!item.children) return item;
    const children = item.children
        .map((child) => filterPurchasingNavigation(child, auth))
        .filter((child): child is NestedSidebarItem => child !== null);
    return children.length ? { ...item, children } : null;
}

function filterAccountingNavigation(
    item: NestedSidebarItem,
    auth: Auth,
): NestedSidebarItem | null {
    const access: Record<string, boolean> = {
        'purchase-request': auth.canViewPurchaseRequests,
        'purchase-request-review': auth.canReviewPurchaseRequests,
        'payment-request': auth.canViewPaymentRequests,
        rekening: auth.canViewAccountingAccounts,
        'invoice-customer-accounting': auth.canViewAccountingCustomerInvoices,
        'invoice-vendor': auth.canViewVendorInvoices,
        reconciliation: auth.canViewReconciliation,
    };
    if (item.id in access && !access[item.id]) return null;
    if (!item.children) return item;
    const children = item.children
        .map((child) => filterAccountingNavigation(child, auth))
        .filter((child): child is NestedSidebarItem => child !== null);
    return children.length ? { ...item, children } : null;
}

function filterOperationalNavigation(
    item: NestedSidebarItem,
    auth: Auth,
): NestedSidebarItem | null {
    if (item.id === 'fleet-units' && !auth.canViewFleetUnits) return null;
    if (
        item.id === 'operational-schedules' &&
        !auth.canViewOperationalSchedules
    )
        return null;
    if (
        item.id === 'operational-reconciliations' &&
        !auth.canViewOperationalReconciliations
    )
        return null;
    if (item.id === 'fleet-monitoring' && !auth.canViewOperationalMonitoring)
        return null;
    if (!item.children) return item;
    const children = item.children
        .map((child) => filterOperationalNavigation(child, auth))
        .filter((child): child is NestedSidebarItem => child !== null);
    return children.length ? { ...item, children } : null;
}

function matchesRoute(pathname: string, route: string) {
    return pathname === route || pathname.startsWith(`${route}/`);
}

function filterSalesNavigation(
    item: NestedSidebarItem,
    auth: Auth,
): NestedSidebarItem | null {
    const access: Record<string, boolean> = {
        customer: auth.canViewCustomers,
        trucking: auth.canViewTrucking,
        trading: auth.canViewTrading,
        quotation: auth.canViewQuotations,
        'po-customer': auth.canViewCustomerPos,
        'surat-jalan': auth.canViewDeliveryNotes,
        'service-completion': auth.canViewServiceCompletions,
        'invoice-customer': auth.canViewCustomerInvoices,
    };
    if (item.id in access && !access[item.id]) {
        return null;
    }

    if (!item.children) {
        return item;
    }

    const children = item.children
        .map((child) => filterSalesNavigation(child, auth))
        .filter((child): child is NestedSidebarItem => child !== null);
    if (children.length === 0) return null;

    return {
        ...item,
        children,
    };
}

export default function AppLayout({
    children,
}: {
    children: React.ReactNode;
    breadcrumbs?: unknown[];
}) {
    const page = usePage<{
        auth: Auth;
        companyBranding?: {
            name?: string | null;
            app_tagline?: string | null;
            app_icon_url?: string;
            favicon_url?: string;
            favicon_type?: string;
        };
        flash: { status?: string; warning?: string };
        employee?: { name?: string };
        template?: { name?: string };
        log?: { action?: string };
        customer?: { name?: string };
    }>();
    const { auth, flash } = page.props;
    const companyName = page.props.companyBranding?.name ?? '';
    const companyTagline = page.props.companyBranding?.app_tagline ?? '';
    const sidebarBrandText = companyTagline || companyName;
    const appIconUrl =
        page.props.companyBranding?.app_icon_url ??
        '/brand/trustindo-icon-blue-green.png';
    const faviconUrl = page.props.companyBranding?.favicon_url;
    const faviconType = page.props.companyBranding?.favicon_type ?? 'image/png';
    useEffect(() => {
        if (!faviconUrl) return;
        const favicon = document.querySelector<HTMLLinkElement>(
            'link[data-company-favicon]',
        );
        if (favicon) {
            favicon.href = faviconUrl;
            favicon.type = faviconType;
        }
    }, [faviconUrl, faviconType]);
    const pageUrl = page.url;
    const [pathname, query = ''] = pageUrl.split('?');
    const canAccessAdminSettings =
        auth.canManageUsers || auth.canViewSettings || auth.canViewAudit;
    const isSettingsOverview =
        canAccessAdminSettings &&
        pathname === '/dashboard' &&
        new URLSearchParams(query).get('panel') === 'settings';
    const isSettingsRoute =
        isSettingsOverview ||
        (canAccessAdminSettings && isSettingsCategoryPath(pathname)) ||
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
    const visibleSalesNavigation = filterSalesNavigation(salesNavigation, auth);
    const visibleAccountingNavigation = filterAccountingNavigation(
        accountingNavigation,
        auth,
    );
    const visiblePurchasingNavigation = filterPurchasingNavigation(
        purchasingNavigation,
        auth,
    );
    const visibleOperationalNavigation = filterOperationalNavigation(
        operationalNavigation,
        auth,
    );
    const visibleHrgaNavigation = auth.canAccessHrga
        ? {
              ...hrgaNavigation,
              children: hrgaNavigation.children
                  ?.map((group) => ({
                      ...group,
                      children: group.children
                          ?.map((item) => {
                              if (item.id === 'hrga-employees')
                                  return auth.canViewEmployees ? item : null;
                              if (item.id === 'hrga-attendance')
                                  return auth.canViewAttendance ? item : null;
                              if (item.id === 'hrga-leave')
                                  return auth.canViewLeave ? item : null;
                              if (item.id === 'hrga-training')
                                  return auth.canViewEmployeeTrainings
                                      ? {
                                            ...item,
                                            href: '/hr-ga/training',
                                            status: undefined,
                                        }
                                      : null;
                              if (item.id === 'hrga-medical')
                                  return auth.canViewMedicalRecords
                                      ? {
                                            ...item,
                                            href: '/hr-ga/medical',
                                            status: undefined,
                                        }
                                      : null;
                              if (item.id === 'hrga-assets')
                                  return auth.canViewCompanyAssets
                                      ? item
                                      : null;
                              return item;
                          })
                          .filter(
                              (item): item is NestedSidebarItem =>
                                  item !== null,
                          ),
                  }))
                  .filter(
                      (group) => group.children && group.children.length > 0,
                  ),
          }
        : null;
    const visibleQmsNavigation = auth.canAccessQms
        ? {
              ...qmsNavigation,
              children: qmsNavigation.children
                  ?.filter(
                      (item) =>
                          item.id !== 'qms-internal-audits' ||
                          auth.canViewInternalAudits,
                  )
                  .filter(
                      (item) =>
                          item.id !== 'qms-problem-records' ||
                          auth.canViewProblemRecords,
                  ),
          }
        : null;
    const hasDepartmentNavigation = Boolean(
        visibleSalesNavigation ||
        visiblePurchasingNavigation ||
        visibleOperationalNavigation ||
        visibleAccountingNavigation ||
        visibleHrgaNavigation ||
        visibleQmsNavigation,
    );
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
                className={`brand-sidebar fixed inset-y-0 left-0 z-50 flex w-[286px] flex-col transition-[width,transform] duration-200 ease-in-out lg:translate-x-0 ${isSidebarCollapsed ? 'lg:w-[76px]' : 'lg:w-[286px]'} ${open ? 'translate-x-0' : '-translate-x-full'}`}
            >
                {auth.canViewSettings ? (
                    <Link
                        href="/perusahaan/profil"
                        prefetch="hover"
                        aria-label={`Profil Perusahaan — ${companyName}`}
                        title={
                            isSidebarCollapsed
                                ? `Profil Perusahaan — ${companyName}`
                                : undefined
                        }
                        onClick={() => setOpen(false)}
                        className={`mx-3 mt-4 mb-5 flex items-center gap-3 rounded-xl border border-sidebar-border bg-sidebar-accent/40 px-3 py-3 transition-colors hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sidebar-ring ${isSidebarCollapsed ? 'lg:justify-center lg:px-1' : ''}`}
                    >
                        <img
                            src={appIconUrl}
                            alt=""
                            className="size-10 shrink-0 object-contain"
                        />
                        <span
                            className={`min-w-0 flex-1 ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                        >
                            <b className="block truncate text-[13px] text-sidebar-foreground">
                                {sidebarBrandText}
                            </b>
                        </span>
                        {!isSidebarCollapsed && <ChevronRight size={14} />}
                    </Link>
                ) : (
                    <div
                        aria-label={companyName}
                        title={isSidebarCollapsed ? companyName : undefined}
                        className={`mx-3 mt-4 mb-5 flex items-center gap-3 rounded-xl border border-sidebar-border bg-sidebar-accent/40 px-3 py-3 ${isSidebarCollapsed ? 'lg:justify-center lg:px-1' : ''}`}
                    >
                        <img
                            src={appIconUrl}
                            alt=""
                            className="size-10 shrink-0 object-contain"
                        />
                        <span
                            className={`min-w-0 flex-1 ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                        >
                            <b className="block truncate text-[13px] text-sidebar-foreground">
                                {sidebarBrandText}
                            </b>
                        </span>
                    </div>
                )}
                <nav
                    aria-label="Navigasi utama"
                    className={`flex-1 overflow-y-auto ${isSidebarCollapsed ? 'px-3 lg:px-2' : 'px-3'}`}
                >
                    <p
                        className={`sidebar-section-label mb-2 px-3 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                    >
                        UTAMA
                    </p>
                    {navigation
                        .filter((item) =>
                            item.href === '/dashboard'
                                ? auth.canViewDashboard
                                : auth.canViewAiManager,
                        )
                        .map((item) => (
                            <Link
                                key={item.href}
                                href={item.href}
                                prefetch="hover"
                                aria-current={
                                    pathname === item.href &&
                                    !isSettingsOverview
                                        ? 'page'
                                        : undefined
                                }
                                aria-label={item.label}
                                onClick={() => {
                                    setOpen(false);
                                }}
                                title={
                                    isSidebarCollapsed ? item.label : undefined
                                }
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
                    {hasDepartmentNavigation && (
                        <>
                            <p
                                className={`sidebar-section-label mt-7 mb-2 px-3 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                            >
                                DEPARTEMEN
                            </p>
                            {departments.map(({ label, icon: Icon }) =>
                                label === 'Sales & Marketing' ? (
                                    visibleSalesNavigation && (
                                        <NestedSidebarNav
                                            key={label}
                                            item={visibleSalesNavigation}
                                            collapsed={isSidebarCollapsed}
                                            onNavigate={() => setOpen(false)}
                                        />
                                    )
                                ) : label === 'Purchasing' &&
                                  visiblePurchasingNavigation ? (
                                    <NestedSidebarNav
                                        key={visiblePurchasingNavigation.id}
                                        item={visiblePurchasingNavigation}
                                        collapsed={isSidebarCollapsed}
                                        onNavigate={() => setOpen(false)}
                                    />
                                ) : label === 'Purchasing' ? null : label ===
                                      'Operasional' &&
                                  visibleOperationalNavigation ? (
                                    <NestedSidebarNav
                                        key={label}
                                        item={visibleOperationalNavigation}
                                        collapsed={isSidebarCollapsed}
                                        onNavigate={() => setOpen(false)}
                                    />
                                ) : label === 'Operasional' ? null : label ===
                                      'Accounting' &&
                                  visibleAccountingNavigation ? (
                                    <NestedSidebarNav
                                        key={label}
                                        item={visibleAccountingNavigation}
                                        collapsed={isSidebarCollapsed}
                                        onNavigate={() => setOpen(false)}
                                    />
                                ) : label === 'Accounting' ? null : label ===
                                      'HR & GA' && visibleHrgaNavigation ? (
                                    <NestedSidebarNav
                                        key={label}
                                        item={visibleHrgaNavigation}
                                        collapsed={isSidebarCollapsed}
                                        onNavigate={() => setOpen(false)}
                                    />
                                ) : label === 'HR & GA' ? null : label ===
                                      'QMS' && visibleQmsNavigation ? (
                                    <NestedSidebarNav
                                        key={label}
                                        item={visibleQmsNavigation}
                                        collapsed={isSidebarCollapsed}
                                        onNavigate={() => setOpen(false)}
                                    />
                                ) : label === 'QMS' ? null : (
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
                        </>
                    )}
                    {canAccessAdminSettings && (
                        <>
                            <p
                                className={`sidebar-section-label sidebar-divider mt-6 mb-2 border-t px-3 pt-5 text-xs font-bold tracking-[.2em] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
                            >
                                ADMINISTRASI
                            </p>
                            <div
                                className={`type-sidebar-menu flex w-full items-center rounded-lg transition-colors ${isSidebarCollapsed ? 'lg:justify-center' : ''} ${isSettingsOverview ? 'sidebar-parent-active' : 'sidebar-parent-inactive'}`}
                            >
                                <Link
                                    href="/dashboard?panel=settings"
                                    prefetch="hover"
                                    aria-current={
                                        isSettingsOverview ? 'page' : undefined
                                    }
                                    onClick={() => setOpen(false)}
                                    aria-label="Pengaturan"
                                    title={
                                        isSidebarCollapsed
                                            ? 'Pengaturan'
                                            : undefined
                                    }
                                    className={`flex min-w-0 flex-1 items-center gap-3 rounded-l-lg px-3 py-3 ${isSidebarCollapsed ? 'lg:h-8 lg:w-8 lg:flex-none lg:justify-center lg:gap-0 lg:p-0' : ''}`}
                                >
                                    <Settings size={16} />
                                    <span
                                        className={
                                            isSidebarCollapsed
                                                ? 'lg:hidden'
                                                : 'flex-1'
                                        }
                                    >
                                        Pengaturan
                                    </span>
                                </Link>
                                <button
                                    type="button"
                                    aria-label={
                                        settingsExpanded
                                            ? 'Tutup submenu Pengaturan'
                                            : 'Buka submenu Pengaturan'
                                    }
                                    aria-expanded={settingsExpanded}
                                    aria-controls="settings-submenu"
                                    onClick={() => {
                                        setExpandedMenus((menus) => ({
                                            ...menus,
                                            settings: !menus.settings,
                                        }));
                                    }}
                                    className={`flex size-10 shrink-0 items-center justify-center rounded-r-lg transition-colors ${isSidebarCollapsed ? 'lg:size-6' : ''}`}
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
                                                        className={`sidebar-item-status shrink-0 text-[10px] ${isSidebarCollapsed ? 'lg:hidden' : ''}`}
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
                                                    item.active
                                                        ? 'page'
                                                        : undefined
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
                        </>
                    )}
                </nav>
            </aside>
            <div
                className={`min-w-0 transition-[margin] duration-200 ease-in-out ${isSidebarCollapsed ? 'lg:ml-[76px]' : 'lg:ml-[286px]'}`}
            >
                <header className="sticky top-0 z-30 flex h-16 min-w-0 items-center justify-between gap-3 border-b border-sidebar-border bg-card px-4 text-card-foreground sm:px-7">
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
                        <UserProfileDropdown
                            location="header"
                            user={auth.user}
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
            </div>
        </div>
    );
}

import type { BreadcrumbItem } from '@/types';

type BreadcrumbPageData = {
    employee?: { name?: string };
    template?: { name?: string };
    log?: { action?: string };
    customer?: { name?: string };
};

const workspace: BreadcrumbItem = {
    title: 'Workspace',
    href: '/dashboard',
};
const settings: BreadcrumbItem = {
    title: 'Settings',
    href: '/dashboard?panel=settings',
};

function page(title: string, href: string): BreadcrumbItem {
    return { title, href };
}

export function getPageBreadcrumbs(
    pathname: string,
    query: string,
    data: BreadcrumbPageData,
): BreadcrumbItem[] {
    if (pathname === '/dashboard') {
        return [
            workspace,
            page(
                new URLSearchParams(query).get('panel') === 'settings'
                    ? 'Settings'
                    : 'Dashboard',
                new URLSearchParams(query).get('panel') === 'settings'
                    ? '/dashboard?panel=settings'
                    : '/dashboard',
            ),
        ];
    }

    if (pathname === '/ai') {
        return [workspace, page('AI Manager', '/ai')];
    }

    if (pathname === '/sales/customers') {
        return [
            workspace,
            page('Sales & Marketing', '/sales/customers'),
            page('Data & Penawaran', '/sales/customers'),
            page('Customer', pathname),
        ];
    }

    if (/^\/sales\/customers\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Sales & Marketing', '/sales/customers'),
            page('Data & Penawaran', '/sales/customers'),
            page('Customer', '/sales/customers'),
            page(data.customer?.name || 'Detail Customer', pathname),
        ];
    }

    const salesPage = [
        {
            base: '/sales/trucking',
            title: 'Kalkulator Trucking',
            category: 'Data & Penawaran',
        },
        {
            base: '/sales/trading',
            title: 'Kalkulator Trading',
            category: 'Data & Penawaran',
        },
        {
            base: '/sales/quotations',
            title: 'Quotation',
            category: 'Data & Penawaran',
        },
        {
            base: '/sales/customer-pos',
            title: 'PO Customer',
            category: 'Penjualan & Penagihan',
        },
        {
            base: '/sales/delivery-notes',
            title: 'Surat Jalan',
            category: 'Penjualan & Penagihan',
        },
        {
            base: '/sales/service-completions',
            title: 'Penyelesaian Jasa',
            category: 'Penjualan & Penagihan',
        },
        {
            base: '/sales/customer-invoices',
            title: 'Invoice Customer',
            category: 'Penjualan & Penagihan',
        },
    ].find(({ base }) => pathname === base || pathname.startsWith(`${base}/`));
    if (salesPage) {
        return [
            workspace,
            page('Sales & Marketing', salesPage.base),
            page(salesPage.category, salesPage.base),
            page(salesPage.title, pathname === `${salesPage.base}/create` ? salesPage.base : pathname),
        ];
    }

    if (pathname.startsWith('/accounting/purchase-requests')) {
        return [
            workspace,
            page('Accounting', '/accounting/purchase-requests'),
            page('Permintaan & Pembayaran', '/accounting/purchase-requests'),
            page('Purchase Request', pathname === '/accounting/purchase-requests/create' ? '/accounting/purchase-requests' : pathname),
            ...(pathname.match(/^\/accounting\/purchase-requests\/\d+$/) ? [page('Detail Draft', pathname)] : []),
        ];
    }

    if (pathname.startsWith('/accounting/payment-requests')) {
        return [
            workspace,
            page('Accounting', '/accounting/payment-requests'),
            page('Permintaan & Pembayaran', '/accounting/payment-requests'),
            page('Payment Request', pathname === '/accounting/payment-requests/create' ? '/accounting/payment-requests' : pathname),
            ...(pathname.match(/^\/accounting\/payment-requests\/\d+$/) ? [page('Detail Draft', pathname)] : []),
        ];
    }

    if (pathname.startsWith('/accounting/accounts')) {
        return [
            workspace,
            page('Accounting', '/accounting/accounts'),
            page('Keuangan & Rekonsiliasi', '/accounting/accounts'),
            page('Rekening', pathname === '/accounting/accounts/create' ? '/accounting/accounts' : pathname),
            ...(pathname.match(/^\/accounting\/accounts\/\d+$/) ? [page('Detail Rekening', pathname)] : []),
        ];
    }

    if (pathname.startsWith('/accounting/vendor-invoices')) {
        return [
            workspace,
            page('Accounting', '/accounting/vendor-invoices'),
            page('Keuangan & Rekonsiliasi', '/accounting/vendor-invoices'),
            page('Invoice Vendor', pathname === '/accounting/vendor-invoices/create' ? '/accounting/vendor-invoices' : pathname),
            ...(pathname.match(/^\/accounting\/vendor-invoices\/\d+$/) ? [page('Detail Draft', pathname)] : []),
        ];
    }

    if (pathname.startsWith('/accounting/reconciliation')) {
        return [
            workspace,
            page('Accounting', '/accounting/reconciliation'),
            page('Keuangan & Rekonsiliasi', '/accounting/reconciliation'),
            page('Rekonsiliasi', pathname === '/accounting/reconciliation/create' ? '/accounting/reconciliation' : pathname),
            ...(pathname.match(/^\/accounting\/reconciliation\/\d+$/) ? [page('Detail Referensi Mutasi', pathname)] : []),
        ];
    }

    if (pathname === '/accounting/customer-invoices' || /^\/accounting\/customer-invoices\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Accounting', '/accounting/customer-invoices'),
            page('Keuangan & Rekonsiliasi', '/accounting/customer-invoices'),
            page('Invoice Customer', '/accounting/customer-invoices'),
            ...(pathname === '/accounting/customer-invoices' ? [] : [page('Detail Draft Invoice', pathname)]),
        ];
    }

    if (pathname === '/perusahaan/profil') {
        return [workspace, settings, page('Profil Perusahaan', pathname)];
    }

    if (pathname === '/settings/users') {
        return [workspace, settings, page('Pengguna & Hak Akses', pathname)];
    }

    if (/^\/settings\/users\/\d+$/.test(pathname)) {
        return [
            workspace,
            settings,
            page('Pengguna & Hak Akses', '/settings/users'),
            page(data.employee?.name || 'Detail Pengguna', pathname),
        ];
    }

    if (pathname === '/settings/integrations') {
        return [workspace, settings, page('Integrasi & API', pathname)];
    }

    if (pathname === '/settings/system') {
        return [workspace, settings, page('Pengaturan Sistem', pathname)];
    }

    if (pathname === '/dokumen/template') {
        return [workspace, settings, page('Template Dokumen', pathname)];
    }

    if (/^\/dokumen\/template\/\d+$/.test(pathname)) {
        return [
            workspace,
            settings,
            page('Template Dokumen', '/dokumen/template'),
            page(data.template?.name || 'Detail Template', pathname),
        ];
    }

    if (pathname === '/settings/audit-logs') {
        return [workspace, settings, page('Keamanan & Audit', pathname)];
    }

    if (/^\/settings\/audit-logs\/\d+$/.test(pathname)) {
        return [
            workspace,
            settings,
            page('Keamanan & Audit', '/settings/audit-logs'),
            page(data.log?.action || 'Detail Audit', pathname),
        ];
    }

    if (pathname === '/settings/profile') {
        return [workspace, settings, page('Profil Pribadi', pathname)];
    }

    if (pathname === '/settings/security') {
        return [workspace, settings, page('Keamanan Akun', pathname)];
    }

    if (pathname === '/settings/appearance') {
        return [workspace, settings, page('Tampilan', pathname)];
    }

    const fallback = pathname.split('/').filter(Boolean).at(-1);
    const title = fallback
        ? fallback
              .replace(/[-_]/g, ' ')
              .replace(/\b\w/g, (character) => character.toUpperCase())
        : 'Workspace';

    return [workspace, page(title, pathname || '/dashboard')];
}

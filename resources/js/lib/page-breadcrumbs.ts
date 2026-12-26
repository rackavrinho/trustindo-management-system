import type { BreadcrumbItem } from '@/types';

type BreadcrumbPageData = {
    employee?: { name?: string };
    template?: { name?: string };
    log?: { action?: string };
    customer?: { name?: string };
    supplier?: { name?: string };
    fleetUnit?: { unit_code?: string };
    quotation?: { supplier_name?: string };
};

const workspace: BreadcrumbItem = {
    title: 'Workspace',
    href: '/dashboard',
};
const settings: BreadcrumbItem = {
    title: 'Pengaturan',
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
                    ? 'Pengaturan'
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

    const qmsPage = [
        {
            base: '/qms/internal-audits',
            title: 'Internal Audit',
            detail: 'audit',
        },
        {
            base: '/qms/problem-records',
            title: 'Problem Record',
            detail: 'problem record',
        },
    ].find(({ base }) => pathname === base || pathname.startsWith(`${base}/`));
    if (qmsPage) {
        const base = [
            workspace,
            page('QMS', qmsPage.base),
            page(qmsPage.title, qmsPage.base),
        ];
        if (pathname.endsWith('/create')) {
            return [...base, page('Tambah data', pathname)];
        }
        if (new RegExp(`^${qmsPage.base}/\\d+/edit$`).test(pathname)) {
            return [...base, page(`Edit ${qmsPage.detail}`, pathname)];
        }
        if (new RegExp(`^${qmsPage.base}/\\d+$`).test(pathname)) {
            return [...base, page(`Detail ${qmsPage.detail}`, pathname)];
        }

        return base;
    }

    if (pathname === '/hr-ga') {
        return [workspace, page('HR & GA', pathname)];
    }

    const hrgaPage = [
        {
            base: '/hr-ga/employees',
            category: 'Administrasi',
            title: 'Karyawan',
            detail: data.employee?.name || 'Detail Karyawan',
        },
        {
            base: '/hr-ga/attendance',
            category: 'Administrasi',
            title: 'Presensi Karyawan',
            detail: 'Detail Presensi',
        },
        {
            base: '/hr-ga/leave',
            category: 'Administrasi',
            title: 'Cuti',
            detail: 'Detail Cuti',
        },
        {
            base: '/hr-ga/training',
            category: 'Pengembangan SDM',
            title: 'Training Karyawan',
            detail: 'Detail Training',
        },
        {
            base: '/hr-ga/medical',
            category: 'Pengembangan SDM',
            title: 'Medical',
            detail: 'Detail Medical',
        },
        {
            base: '/hr-ga/company-assets',
            category: 'General Affairs',
            title: 'Barang Perusahaan',
            detail: 'Detail Barang Perusahaan',
        },
    ].find(({ base }) => pathname === base || pathname.startsWith(`${base}/`));
    if (hrgaPage) {
        const base = [
            workspace,
            page('HR & GA', hrgaPage.base),
            page(hrgaPage.category, hrgaPage.base),
            page(hrgaPage.title, hrgaPage.base),
        ];
        if (pathname.endsWith('/create')) {
            return [...base, page('Tambah data', pathname)];
        }
        if (/^\/hr-ga\/.+\/\d+\/edit$/.test(pathname)) {
            return [...base, page(`Edit ${hrgaPage.title}`, pathname)];
        }
        if (/^\/hr-ga\/.+\/\d+$/.test(pathname)) {
            return [...base, page(hrgaPage.detail, pathname)];
        }

        return base;
    }

    if (pathname === '/purchasing/suppliers') {
        return [
            workspace,
            page('Purchasing', pathname),
            page('Vendor & Penawaran', pathname),
            page('Supplier & Vendor', pathname),
        ];
    }

    if (/^\/purchasing\/suppliers\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Purchasing', '/purchasing/suppliers'),
            page('Vendor & Penawaran', '/purchasing/suppliers'),
            page('Supplier & Vendor', '/purchasing/suppliers'),
            page(data.supplier?.name || 'Detail Supplier', pathname),
        ];
    }

    if (
        pathname === '/purchasing/vendor-quotations' ||
        pathname === '/purchasing/vendor-quotations/create'
    ) {
        return [
            workspace,
            page('Purchasing', pathname),
            page('Vendor & Penawaran', pathname),
            page('Quotation Vendor', '/purchasing/vendor-quotations'),
            ...(pathname.endsWith('/create')
                ? [page('Catat Draft', pathname)]
                : []),
        ];
    }

    if (/^\/purchasing\/vendor-quotations\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Purchasing', '/purchasing/vendor-quotations'),
            page('Vendor & Penawaran', '/purchasing/vendor-quotations'),
            page('Quotation Vendor', '/purchasing/vendor-quotations'),
            page(
                data.quotation?.supplier_name || 'Detail Quotation Vendor',
                pathname,
            ),
        ];
    }

    if (pathname.startsWith('/purchasing/approved-purchase-requests')) {
        const base = [
            workspace,
            page('Purchasing', pathname),
            page('Proses Pembelian', pathname),
            page('Purchase Request Disetujui', pathname),
        ];
        return pathname === '/purchasing/approved-purchase-requests'
            ? base
            : [...base, page('Detail Purchase Request', pathname)];
    }

    if (
        pathname === '/purchasing/vendor-invoices' ||
        /^\/purchasing\/vendor-invoices\/\d+$/.test(pathname)
    ) {
        return [
            workspace,
            page('Purchasing', pathname),
            page('Proses Pembelian', pathname),
            page('Invoice Vendor', '/purchasing/vendor-invoices'),
            ...(pathname === '/purchasing/vendor-invoices'
                ? []
                : [page('Detail Invoice Vendor', pathname)]),
        ];
    }

    if (
        pathname === '/purchasing/vendor-purchase-orders' ||
        pathname === '/purchasing/vendor-purchase-orders/create'
    ) {
        return [
            workspace,
            page('Purchasing', pathname),
            page('Proses Pembelian', pathname),
            page('Purchase Order (PO)', '/purchasing/vendor-purchase-orders'),
            ...(pathname.endsWith('/create')
                ? [page('Buat Draft', pathname)]
                : []),
        ];
    }

    if (/^\/purchasing\/vendor-purchase-orders\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Purchasing', '/purchasing/vendor-purchase-orders'),
            page('Proses Pembelian', '/purchasing/vendor-purchase-orders'),
            page('Purchase Order (PO)', '/purchasing/vendor-purchase-orders'),
            page('Detail Draft', pathname),
        ];
    }

    if (
        pathname === '/purchasing/goods-receipts' ||
        pathname === '/purchasing/goods-receipts/create'
    ) {
        return [
            workspace,
            page('Purchasing', pathname),
            page('Proses Pembelian', pathname),
            page('Penerimaan Barang', '/purchasing/goods-receipts'),
            ...(pathname.endsWith('/create')
                ? [page('Catat Draft', pathname)]
                : []),
        ];
    }

    if (/^\/purchasing\/goods-receipts\/\d+$/.test(pathname)) {
        return [
            workspace,
            page('Purchasing', '/purchasing/goods-receipts'),
            page('Proses Pembelian', '/purchasing/goods-receipts'),
            page('Penerimaan Barang', '/purchasing/goods-receipts'),
            page('Detail Draft', pathname),
        ];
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

    if (
        pathname === '/operational/fleet-units' ||
        pathname === '/operational/fleet-units/create' ||
        /^\/operational\/fleet-units\/\d+$/.test(pathname)
    ) {
        return [
            workspace,
            page('Operasional', '/operational/fleet-units'),
            page('Armada & Penjadwalan', '/operational/fleet-units'),
            page('Unit', '/operational/fleet-units'),
            ...(pathname.endsWith('/create')
                ? [page('Tambah Unit', pathname)]
                : /^\/operational\/fleet-units\/\d+$/.test(pathname)
                  ? [page('Detail Unit', pathname)]
                  : []),
        ];
    }

    if (
        pathname === '/operational/schedules' ||
        pathname === '/operational/schedules/create' ||
        /^\/operational\/schedules\/\d+$/.test(pathname)
    ) {
        return [
            workspace,
            page('Operasional', '/operational/schedules'),
            page('Armada & Penjadwalan', '/operational/schedules'),
            page('Schedule', '/operational/schedules'),
            ...(pathname.endsWith('/create')
                ? [page('Tambah Schedule', pathname)]
                : /^\/operational\/schedules\/\d+$/.test(pathname)
                  ? [page('Detail Schedule', pathname)]
                  : []),
        ];
    }

    if (pathname === '/operational/fleet-monitoring') {
        return [
            workspace,
            page('Operasional', pathname),
            page('Armada & Penjadwalan', pathname),
            page('Monitoring Armada', pathname),
        ];
    }

    if (pathname.startsWith('/operational/reconciliations')) {
        return [
            workspace,
            page('Operasional', '/operational/schedules'),
            page('Rekonsil Operasional', '/operational/reconciliations'),
            ...(pathname.endsWith('/create')
                ? [page('Catat Rekonsil', pathname)]
                : /^\/operational\/reconciliations\/\d+$/.test(pathname)
                  ? [page('Detail Rekonsil', pathname)]
                  : []),
        ];
    }

    if (
        pathname === '/operational/delivery-notes/create' ||
        /^\/operational\/delivery-notes\/\d+$/.test(pathname)
    ) {
        return [
            workspace,
            page('Operasional', '/operational/schedules'),
            page('Surat Jalan Customer', pathname),
            ...(pathname.endsWith('/create')
                ? [page('Tambah Surat Jalan', pathname)]
                : [page('Detail Surat Jalan', pathname)]),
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
            page(
                salesPage.title,
                pathname === `${salesPage.base}/create`
                    ? salesPage.base
                    : pathname,
            ),
        ];
    }

    if (pathname.startsWith('/accounting/purchase-requests')) {
        return [
            workspace,
            page('Accounting', '/accounting/purchase-requests'),
            page('Permintaan & Pembayaran', '/accounting/purchase-requests'),
            page(
                'Purchase Request',
                pathname === '/accounting/purchase-requests/create'
                    ? '/accounting/purchase-requests'
                    : pathname,
            ),
            ...(pathname === '/accounting/purchase-requests/review'
                ? [page('Review Purchase Request', pathname)]
                : pathname.startsWith('/accounting/purchase-requests/review/')
                  ? [
                        page(
                            'Review Purchase Request',
                            '/accounting/purchase-requests/review',
                        ),
                        page('Detail Pengajuan', pathname),
                    ]
                  : pathname.match(/^\/accounting\/purchase-requests\/\d+$/)
                    ? [page('Detail Purchase Request', pathname)]
                    : []),
        ];
    }

    if (pathname.startsWith('/accounting/payment-requests')) {
        return [
            workspace,
            page('Accounting', '/accounting/payment-requests'),
            page('Permintaan & Pembayaran', '/accounting/payment-requests'),
            page(
                'Payment Request',
                pathname === '/accounting/payment-requests/create'
                    ? '/accounting/payment-requests'
                    : pathname,
            ),
            ...(pathname.match(/^\/accounting\/payment-requests\/\d+$/)
                ? [page('Detail Draft', pathname)]
                : []),
        ];
    }

    if (pathname.startsWith('/accounting/accounts')) {
        return [
            workspace,
            page('Accounting', '/accounting/accounts'),
            page('Keuangan & Rekonsiliasi', '/accounting/accounts'),
            page(
                'Rekening',
                pathname === '/accounting/accounts/create'
                    ? '/accounting/accounts'
                    : pathname,
            ),
            ...(pathname.match(/^\/accounting\/accounts\/\d+$/)
                ? [page('Detail Rekening', pathname)]
                : []),
        ];
    }

    if (pathname.startsWith('/accounting/vendor-invoices')) {
        return [
            workspace,
            page('Accounting', '/accounting/vendor-invoices'),
            page('Keuangan & Rekonsiliasi', '/accounting/vendor-invoices'),
            page(
                'Invoice Vendor',
                pathname === '/accounting/vendor-invoices/create'
                    ? '/accounting/vendor-invoices'
                    : pathname,
            ),
            ...(pathname.match(/^\/accounting\/vendor-invoices\/\d+$/)
                ? [page('Detail Draft', pathname)]
                : []),
        ];
    }

    if (pathname.startsWith('/accounting/reconciliation')) {
        return [
            workspace,
            page('Accounting', '/accounting/reconciliation'),
            page('Keuangan & Rekonsiliasi', '/accounting/reconciliation'),
            page(
                'Rekonsiliasi',
                pathname === '/accounting/reconciliation/create'
                    ? '/accounting/reconciliation'
                    : pathname,
            ),
            ...(pathname.match(/^\/accounting\/reconciliation\/\d+$/)
                ? [page('Detail Referensi Mutasi', pathname)]
                : []),
        ];
    }

    if (
        pathname === '/accounting/customer-invoices' ||
        /^\/accounting\/customer-invoices\/\d+$/.test(pathname)
    ) {
        return [
            workspace,
            page('Accounting', '/accounting/customer-invoices'),
            page('Keuangan & Rekonsiliasi', '/accounting/customer-invoices'),
            page('Invoice Customer', '/accounting/customer-invoices'),
            ...(pathname === '/accounting/customer-invoices'
                ? []
                : [page('Detail Draft Invoice', pathname)]),
        ];
    }

    if (pathname === '/perusahaan/profil') {
        return [workspace, settings, page('Profil Perusahaan', pathname)];
    }

    if (pathname === '/settings/users') {
        return [workspace, settings, page('Manajemen Pengguna', pathname)];
    }

    if (pathname === '/settings/users/create') {
        return [
            workspace,
            settings,
            page('Manajemen Pengguna', '/settings/users'),
            page('Tambah Pengguna', pathname),
        ];
    }

    if (/^\/settings\/users\/\d+$/.test(pathname)) {
        return [
            workspace,
            settings,
            page('Manajemen Pengguna', '/settings/users'),
            page(data.employee?.name || 'Detail Pengguna', pathname),
        ];
    }

    if (pathname === '/account/initial-password') {
        return [
            workspace,
            page('Keamanan Akun', pathname),
            page('Ganti Password Awal', pathname),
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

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

    if (pathname === '/settings/system') {
        return [workspace, settings, page('Integrasi & API', pathname)];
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

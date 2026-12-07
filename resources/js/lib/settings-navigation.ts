import {
    Building2,
    Database,
    FileText,
    Settings2,
    ShieldCheck,
    UsersRound,
} from 'lucide-react';
import type { Auth } from '@/types/auth';

type SettingsPermission = 'canViewSettings' | 'canViewAudit' | 'canManageUsers';

const settingsCategories = [
    {
        id: 'user-management',
        title: 'Manajemen Pengguna',
        description: 'Kelola akun, role, dan hak akses modul pengguna.',
        icon: UsersRound,
        href: '/settings/users',
        permission: 'canManageUsers',
    },
    {
        id: 'company',
        title: 'Profil Perusahaan',
        description: 'Nama, alamat, logo, dan identitas perusahaan.',
        icon: Building2,
        href: '/perusahaan/profil',
    },
    {
        id: 'integrations',
        title: 'Integrasi & API',
        description: 'Kelola koneksi layanan eksternal dan konfigurasi API.',
        icon: Settings2,
        href: '/settings/integrations',
        permission: 'canViewSettings',
    },
    {
        id: 'database',
        title: 'Database',
        description:
            'Pusat data karyawan, customer, supplier, unit, rekening, dan tarif tol.',
        icon: Database,
    },
    {
        id: 'templates',
        title: 'Template Dokumen',
        description: 'Quotation, PO, invoice, BAST, dan dokumen QMS.',
        icon: FileText,
        href: '/dokumen/template',
    },
    {
        id: 'security-audit',
        title: 'Keamanan & Audit',
        description: 'Tinjau riwayat aktivitas dan perubahan pada sistem.',
        icon: ShieldCheck,
        href: '/settings/audit-logs',
        permission: 'canViewAudit',
    },
] as const;

export function getSettingsNavigation(auth: Auth, pathname: string) {
    return settingsCategories.map((category) => {
        const allowed =
            !('permission' in category) ||
            auth[category.permission as SettingsPermission];
        const href = allowed && 'href' in category ? category.href : undefined;
        const active =
            href !== undefined &&
            (pathname === href || pathname.startsWith(`${href}/`));

        return {
            ...category,
            href,
            active,
            status: !('href' in category)
                ? 'Belum tersedia.'
                : allowed
                  ? undefined
                  : 'Akses dibatasi untuk akun ini.',
        };
    });
}

export function isSettingsCategoryPath(pathname: string) {
    return settingsCategories.some(
        (category) =>
            'href' in category &&
            (pathname === category.href ||
                pathname.startsWith(`${category.href}/`)),
    );
}

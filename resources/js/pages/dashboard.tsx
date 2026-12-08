import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowUpRight,
    BriefcaseBusiness,
    Building2,
    Calculator,
    CircleAlert,
    ClipboardList,
    FileText,
    Package,
    ShieldCheck,
    Truck,
    UsersRound,
} from 'lucide-react';
import type { Auth } from '@/types/auth';

type Department = { id: number; name: string };
type Metric = { label: string; count: number };
type SummarySection = { name: string; metrics: Metric[] };
type Activity = {
    id: number;
    type: string;
    department: string;
    status: string | null;
    updated_at: string;
};

const statusLabels: Record<string, string> = {
    draft: 'Draft',
    released: 'Dirilis',
    recorded: 'Tercatat',
    submitted: 'Diajukan',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    scheduled: 'Terjadwal',
    in_progress: 'Berlangsung',
    completed: 'Selesai',
    open: 'Terbuka',
};

const actionableStatuses = new Set([
    'draft',
    'submitted',
    'scheduled',
    'in_progress',
    'open',
]);

const masterDataLabels = new Set(['Customer', 'Supplier', 'Unit', 'Karyawan']);

const departmentIcons: Record<string, typeof Building2> = {
    'Sales & Marketing': BriefcaseBusiness,
    Purchasing: Package,
    Operasional: Truck,
    'HR & GA': UsersRound,
    Accounting: Calculator,
    QMS: ShieldCheck,
};

const departmentColors: Record<string, string> = {
    'Sales & Marketing': 'bg-blue-500',
    Purchasing: 'bg-violet-500',
    Operasional: 'bg-cyan-500',
    'HR & GA': 'bg-emerald-500',
    Accounting: 'bg-amber-500',
    QMS: 'bg-rose-500',
};

function departmentRouteOptions(auth: Auth): Record<string, string[]> {
    return {
        'Sales & Marketing': [
            ...(auth.canViewCustomers ? ['/sales/customers'] : []),
            ...(auth.canViewQuotations ? ['/sales/quotations'] : []),
            ...(auth.canViewCustomerPos ? ['/sales/customer-pos'] : []),
            ...(auth.canViewDeliveryNotes ? ['/sales/delivery-notes'] : []),
            ...(auth.canViewTrucking ? ['/sales/trucking'] : []),
            ...(auth.canViewTrading ? ['/sales/trading'] : []),
        ],
        Purchasing: [
            ...(auth.canViewSuppliers ? ['/purchasing/suppliers'] : []),
            ...(auth.canViewVendorQuotations
                ? ['/purchasing/vendor-quotations']
                : []),
            ...(auth.canViewVendorPurchaseOrders
                ? ['/purchasing/vendor-purchase-orders']
                : []),
            ...(auth.canViewGoodsReceipts
                ? ['/purchasing/goods-receipts']
                : []),
            ...(auth.canViewPurchasingVendorInvoices
                ? ['/purchasing/vendor-invoices']
                : []),
        ],
        Operasional: [
            ...(auth.canViewFleetUnits ? ['/operational/fleet-units'] : []),
            ...(auth.canViewOperationalSchedules
                ? ['/operational/schedules']
                : []),
            ...(auth.canViewOperationalReconciliations
                ? ['/operational/reconciliations']
                : []),
            ...(auth.canViewOperationalMonitoring
                ? ['/operational/fleet-monitoring']
                : []),
        ],
        'HR & GA': [
            ...(auth.canViewEmployees ? ['/hr-ga/employees'] : []),
            ...(auth.canViewAttendance ? ['/hr-ga/attendance'] : []),
            ...(auth.canViewLeave ? ['/hr-ga/leave'] : []),
            ...(auth.canViewCompanyAssets ? ['/hr-ga/company-assets'] : []),
        ],
        Accounting: [
            ...(auth.canReviewPurchaseRequests
                ? ['/accounting/purchase-requests/review']
                : auth.canViewPurchaseRequests
                  ? ['/accounting/purchase-requests']
                  : []),
            ...(auth.canViewPaymentRequests
                ? ['/accounting/payment-requests']
                : []),
            ...(auth.canViewAccountingCustomerInvoices
                ? ['/accounting/customer-invoices']
                : []),
            ...(auth.canViewVendorInvoices
                ? ['/accounting/vendor-invoices']
                : []),
            ...(auth.canViewAccountingAccounts ? ['/accounting/accounts'] : []),
            ...(auth.canViewReconciliation
                ? ['/accounting/reconciliation']
                : []),
        ],
        QMS: [
            ...(auth.canViewInternalAudits ? ['/qms/internal-audits'] : []),
            ...(auth.canViewProblemRecords ? ['/qms/problem-records'] : []),
        ],
    };
}

function formatDate(value: string): string {
    return new Date(value).toLocaleString('id-ID', {
        timeZone: 'Asia/Jakarta',
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

export default function Dashboard({
    summary,
    activities,
    departments,
}: {
    summary: SummarySection[];
    activities: Activity[];
    departments: Department[];
}) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const allMetrics = summary.flatMap((section) => section.metrics);
    const visibleDocuments = allMetrics.filter(
        (metric) => !masterDataLabels.has(metric.label),
    );
    const documentTotal = visibleDocuments.reduce(
        (total, metric) => total + metric.count,
        0,
    );
    const masterDataTotal = allMetrics
        .filter((metric) => masterDataLabels.has(metric.label))
        .reduce((total, metric) => total + metric.count, 0);
    const attention = activities
        .filter(
            (activity) =>
                activity.status !== null &&
                actionableStatuses.has(activity.status),
        )
        .slice(0, 4);
    const largestDepartmentTotal = Math.max(
        0,
        ...summary.map((section) =>
            section.metrics
                .filter((metric) => !masterDataLabels.has(metric.label))
                .reduce((total, metric) => total + metric.count, 0),
        ),
    );
    const visibleSectionNames = new Set(summary.map((section) => section.name));
    const departmentRoutes = departmentRouteOptions(auth);
    const dashboardScope =
        auth.scope === 'Seluruh perusahaan'
            ? auth.scope
            : departments.map((department) => department.name).join(', ') ||
              'Tidak ada Department dalam cakupan akses';
    const quickDepartments = departments.flatMap((department) => {
        const href = departmentRoutes[department.name]?.[0];
        if (!href) return [];

        const section = summary.find((item) => item.name === department.name);

        return [
            {
                ...department,
                href,
                count:
                    section?.metrics.reduce(
                        (total, metric) => total + metric.count,
                        0,
                    ) ?? 0,
                hasSummary: visibleSectionNames.has(department.name),
            },
        ];
    });

    return (
        <div className="space-y-4 sm:space-y-5">
            <Head title="Dashboard" />
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="type-page-title tracking-tight text-foreground">
                        Dashboard
                    </h1>
                    <p className="mt-1 text-[13px] text-muted-foreground">
                        Ringkasan aktivitas perusahaan sesuai hak akses Anda.
                    </p>
                </div>
                <div className="rounded-lg border border-border bg-card px-3 py-2 text-xs text-muted-foreground">
                    <span className="font-medium">
                        {new Date().toLocaleDateString('id-ID', {
                            timeZone: 'Asia/Jakarta',
                            day: 'numeric',
                            month: 'long',
                            year: 'numeric',
                        })}
                    </span>
                    <span className="ml-2">· {dashboardScope}</span>
                </div>
            </div>

            <section
                className="relative flex min-h-[88px] items-center overflow-hidden rounded-2xl px-5 py-4 text-white sm:px-7"
                style={{ backgroundColor: 'var(--sidebar-interaction)' }}
            >
                <div className="pointer-events-none absolute -top-20 -right-5 size-64 rounded-full border border-primary-foreground/15 shadow-[0_0_0_30px_rgba(255,255,255,.035),0_0_0_60px_rgba(255,255,255,.025)]" />
                <h2 className="relative text-2xl font-bold tracking-tight">
                    Selamat datang kembali!
                </h2>
            </section>

            <section
                className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4"
                aria-label="Indikator bisnis"
            >
                <KpiCard
                    icon={FileText}
                    label="Dokumen terpantau"
                    value={documentTotal}
                    detail="Dokumen aktif yang dapat diakses"
                />
                <KpiCard
                    icon={Package}
                    label="Data master"
                    value={masterDataTotal}
                    detail="Customer, supplier, unit, dan karyawan"
                />
                <KpiCard
                    icon={CircleAlert}
                    label="Perlu tindak lanjut"
                    value={attention.length}
                    detail="Pada daftar aktivitas terbaru"
                    emphasis={attention.length > 0}
                />
                <KpiCard
                    icon={Building2}
                    label="Departemen berakses"
                    value={departments.length}
                    detail="Sesuai module access dan scope"
                />
            </section>

            <div className="grid gap-4 xl:grid-cols-[1.35fr_1fr]">
                <section className="panel min-w-0 p-4 sm:p-5">
                    <div className="mb-4">
                        <h2 className="type-section-title">
                            Ringkasan Dokumen Bisnis
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Jumlah record aktif pada modul yang dapat Anda
                            akses.
                        </p>
                    </div>
                    {summary.some((section) =>
                        section.metrics.some(
                            (metric) => !masterDataLabels.has(metric.label),
                        ),
                    ) ? (
                        <div className="space-y-4">
                            {summary.map((section) => {
                                const total = section.metrics
                                    .filter(
                                        (metric) =>
                                            !masterDataLabels.has(metric.label),
                                    )
                                    .reduce(
                                        (sum, metric) => sum + metric.count,
                                        0,
                                    );
                                if (
                                    !section.metrics.some(
                                        (metric) =>
                                            !masterDataLabels.has(metric.label),
                                    )
                                ) {
                                    return null;
                                }

                                const width =
                                    largestDepartmentTotal > 0
                                        ? `${(total / largestDepartmentTotal) * 100}%`
                                        : '0%';

                                return (
                                    <div
                                        className="grid grid-cols-[minmax(92px,140px)_1fr_auto] items-center gap-3"
                                        key={section.name}
                                    >
                                        <span className="truncate text-xs font-medium text-foreground">
                                            {section.name}
                                        </span>
                                        <span className="h-2.5 overflow-hidden rounded-full bg-muted">
                                            <span
                                                className={`block h-full rounded-full ${departmentColors[section.name] ?? 'bg-primary'}`}
                                                style={{ width }}
                                                role="img"
                                                aria-label={`${section.name}: ${total.toLocaleString('id-ID')} dokumen`}
                                            />
                                        </span>
                                        <span className="min-w-8 text-right text-xs font-semibold text-foreground tabular-nums">
                                            {total.toLocaleString('id-ID')}
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    ) : (
                        <EmptyState>
                            Belum ada ringkasan dokumen pada akses Anda.
                        </EmptyState>
                    )}
                </section>

                <section className="panel min-w-0 p-4 sm:p-5">
                    <div className="mb-4">
                        <h2 className="type-section-title">Pusat Perhatian</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Aktivitas terbaru dengan status yang masih aktif.
                        </p>
                    </div>
                    {attention.length > 0 ? (
                        <div className="divide-y divide-divider">
                            {attention.map((activity) => (
                                <div
                                    className="flex min-w-0 items-center gap-3 py-3 first:pt-0 last:pb-0"
                                    key={`${activity.type}-${activity.id}`}
                                >
                                    <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                        <ClipboardList
                                            aria-hidden="true"
                                            size={15}
                                        />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-medium">
                                            {activity.type} #{activity.id}
                                        </span>
                                        <span className="mt-0.5 block truncate text-xs text-muted-foreground">
                                            {activity.department} ·{' '}
                                            {formatDate(activity.updated_at)}
                                        </span>
                                    </span>
                                    <StatusBadge status={activity.status} />
                                </div>
                            ))}
                        </div>
                    ) : (
                        <EmptyState>
                            Tidak ada aktivitas terbaru dengan status yang
                            memerlukan tindak lanjut.
                        </EmptyState>
                    )}
                </section>
            </div>

            <section>
                <div className="mb-3 flex items-end justify-between gap-3">
                    <div>
                        <h2 className="type-section-title">Akses Departemen</h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Menu yang tersedia pada module access dan scope
                            Anda.
                        </p>
                    </div>
                </div>
                {quickDepartments.length > 0 ? (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {quickDepartments.map((department) => {
                            const Icon =
                                departmentIcons[department.name] ?? Building2;

                            return (
                                <Link
                                    className="panel group flex min-w-0 items-center gap-3 p-4 transition-colors hover:border-primary/40 hover:bg-accent/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    href={department.href}
                                    key={department.id}
                                >
                                    <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-primary">
                                        <Icon size={18} aria-hidden="true" />
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate text-sm font-semibold">
                                            {department.name}
                                        </span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {department.hasSummary
                                                ? `${department.count.toLocaleString('id-ID')} record aktif yang dapat dilihat`
                                                : 'Buka menu yang Anda miliki aksesnya'}
                                        </span>
                                    </span>
                                    <ArrowUpRight
                                        className="shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"
                                        size={16}
                                        aria-hidden="true"
                                    />
                                </Link>
                            );
                        })}
                    </div>
                ) : (
                    <p className="panel px-4 py-6 text-center text-sm text-muted-foreground">
                        Belum ada menu departemen yang tersedia pada akses Anda.
                    </p>
                )}
            </section>

            <section className="panel min-w-0 p-4 sm:p-5">
                <div className="mb-3 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <h2 className="type-section-title">
                            Aktivitas Bisnis Terbaru
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Maksimal 10 dokumen terbaru yang dapat Anda akses.
                        </p>
                    </div>
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {activities.length.toLocaleString('id-ID')} dokumen
                    </span>
                </div>
                {activities.length > 0 ? (
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[620px] text-left text-sm">
                            <thead>
                                <tr className="border-b border-border text-xs text-muted-foreground">
                                    <th className="px-3 py-2.5 font-medium">
                                        Dokumen
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Departemen
                                    </th>
                                    <th className="px-3 py-2.5 font-medium">
                                        Diperbarui
                                    </th>
                                    <th className="px-3 py-2.5 text-right font-medium">
                                        Status
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-divider">
                                {activities.map((activity) => (
                                    <tr
                                        className="transition-colors hover:bg-muted/30"
                                        key={`${activity.type}-${activity.id}`}
                                    >
                                        <td className="px-3 py-3 font-medium text-foreground">
                                            {activity.type} #{activity.id}
                                        </td>
                                        <td className="px-3 py-3 text-muted-foreground">
                                            {activity.department}
                                        </td>
                                        <td className="px-3 py-3 text-xs whitespace-nowrap text-muted-foreground">
                                            {formatDate(activity.updated_at)}
                                        </td>
                                        <td className="px-3 py-3 text-right">
                                            <StatusBadge
                                                status={activity.status}
                                            />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <EmptyState>
                        Belum ada aktivitas bisnis pada cakupan akses Anda.
                    </EmptyState>
                )}
            </section>
        </div>
    );
}

function KpiCard({
    icon: Icon,
    label,
    value,
    detail,
    emphasis = false,
}: {
    icon: typeof FileText;
    label: string;
    value: number;
    detail: string;
    emphasis?: boolean;
}) {
    return (
        <section className="panel min-w-0 p-4 sm:p-5">
            <div className="flex items-start justify-between gap-2">
                <p className="truncate text-xs font-medium text-muted-foreground sm:text-sm">
                    {label}
                </p>
                <span
                    className={`flex size-8 shrink-0 items-center justify-center rounded-lg ${emphasis ? 'bg-amber-500/10 text-amber-700 dark:text-amber-300' : 'bg-accent text-primary'}`}
                >
                    <Icon size={16} aria-hidden="true" />
                </span>
            </div>
            <p className="type-kpi mt-2 text-foreground tabular-nums">
                {value.toLocaleString('id-ID')}
            </p>
            <p className="mt-1 line-clamp-2 text-[11px] text-muted-foreground sm:text-xs">
                {detail}
            </p>
        </section>
    );
}

function StatusBadge({ status }: { status: string | null }) {
    if (!status) {
        return (
            <span className="inline-flex rounded-md bg-muted px-2 py-1 text-xs text-muted-foreground">
                Tidak ada status
            </span>
        );
    }

    const active = actionableStatuses.has(status);

    return (
        <span
            className={`inline-flex rounded-md px-2 py-1 text-xs whitespace-nowrap ${active ? 'bg-amber-500/10 text-amber-800 dark:text-amber-200' : 'bg-muted text-muted-foreground'}`}
        >
            {statusLabels[status] ?? status}
        </span>
    );
}

function EmptyState({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-lg border border-dashed border-border px-4 py-7 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}

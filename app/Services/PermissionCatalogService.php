<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PermissionCatalogService
{
    /** @return list<array<string, mixed>> */
    public function grouped(): array
    {
        return array_values(Permission::query()->orderBy('slug')->get()->map(function (Permission $permission): array {
            [$module, $submenu] = $this->location($permission->slug);
            $sensitive = $this->isSensitive($permission->slug);
            $unassignable = in_array($permission->slug, config('rbac.role_unassignable_permissions', []), true);

            return [
                'id' => $permission->id,
                'slug' => $permission->slug,
                'name' => $this->actionLabel($permission->slug, $permission->name),
                'description' => $permission->description,
                'module' => $module,
                'module_label' => config('rbac.module_labels.'.$module, 'Lainnya'),
                'submenu' => $submenu,
                'action' => $this->actionLabel($permission->slug, $permission->name),
                'sensitive' => $sensitive,
                'bulk_selectable' => ! $sensitive && ! $unassignable,
                'assignable' => ! $unassignable,
                'unavailable_reason' => $unassignable ? 'Belum dapat diberikan pada role bersama karena cakupan data medis memerlukan otorisasi khusus.' : null,
            ];
        })->all());
    }

    /** @param list<string> $slugs */
    public function validateForRole(Role $role, array $slugs): void
    {
        $businessRoles = array_keys(config('rbac.business_roles', []));
        if (! in_array($role->slug, $businessRoles, true)) {
            throw ValidationException::withMessages(['role' => 'Role legacy tidak dapat diubah melalui editor role bisnis.']);
        }

        $known = Permission::query()->whereIn('slug', $slugs)->pluck('slug')->all();
        if (count($known) !== count(array_unique($slugs))) {
            throw ValidationException::withMessages(['permission_slugs' => 'Katalog permission berubah atau berisi identifier yang tidak dikenal. Muat ulang halaman.']);
        }

        $selected = array_fill_keys($slugs, true);
        $forbidden = config('rbac.role_unassignable_permissions', []);
        foreach ($slugs as $slug) {
            if (in_array($slug, $forbidden, true)) {
                throw ValidationException::withMessages(['permission_slugs' => 'Permission Medical tidak dapat diberikan pada role bersama.']);
            }

            $roleAllowlist = config('rbac.permission_role_allowlist', []);
            $allowedRoles = is_array($roleAllowlist) ? ($roleAllowlist[$slug] ?? null) : null;
            if (is_array($allowedRoles) && ! in_array($role->slug, $allowedRoles, true)) {
                throw ValidationException::withMessages(['permission_slugs' => 'Permission Medical hanya dapat diberikan kepada role Super Admin atau Admin.']);
            }

            if ($role->slug !== 'super_admin' && in_array($slug, config('rbac.non_super_admin_forbidden_permissions', []), true)) {
                throw ValidationException::withMessages(['permission_slugs' => 'Permission administratif hanya dapat diberikan kepada Super Admin.']);
            }
        }

        if ($role->slug === 'super_admin') {
            $missing = array_diff(config('rbac.protected_super_admin_permissions', []), $slugs);
            if ($missing !== []) {
                throw ValidationException::withMessages(['permission_slugs' => 'Permission minimum Super Admin tidak dapat dicabut: '.implode(', ', $missing).'.']);
            }
        }

        foreach (config('rbac.permission_dependencies', []) as $permission => $dependencies) {
            if (! isset($selected[$permission])) {
                continue;
            }

            $missing = array_values(array_filter($dependencies, fn (string $dependency): bool => ! isset($selected[$dependency])));
            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'permission_slugs' => $permission.' membutuhkan '.implode(', ', $missing).'. Pilih permission prasyarat secara eksplisit.',
                ]);
            }
        }
    }

    public function isSensitive(string $slug): bool
    {
        return in_array($slug, config('rbac.role_unassignable_permissions', []), true)
            || str_starts_with($slug, 'medical_records.')
            || in_array($slug, config('rbac.non_super_admin_forbidden_permissions', []), true)
            || str_ends_with($slug, '.approve')
            || str_ends_with($slug, '.reject')
            || str_ends_with($slug, '.review')
            || str_ends_with($slug, '.assign_department')
            || str_ends_with($slug, '.cross_department')
            || str_ends_with($slug, '.release')
            || str_contains($slug, 'status');
    }

    /** @return array{string, string} */
    private function location(string $slug): array
    {
        $special = [
            'customer_invoices.accounting_view' => ['accounting', 'Invoice Customer'],
            'customer_pos.view_for_invoicing' => ['accounting', 'Invoice Customer'],
            'hr_ga.access' => ['hr_ga', 'Akses HR & GA'],
            'qms.access' => ['qms', 'Akses QMS'],
        ];
        if (isset($special[$slug])) {
            return $special[$slug];
        }

        $starts = [
            'dashboard.' => ['dashboard', 'Dashboard'],
            'users.' => ['user_management', 'Pengguna'],
            'roles.' => ['user_management', 'Peran & Permission'],
            'audit_logs.' => ['user_management', 'Audit Log'],
            'settings.' => ['settings', 'Pengaturan Sistem'],
            'customers.' => ['sales', 'Customer'],
            'trucking_calculations.' => ['sales', 'Kalkulator Trucking'],
            'trading_calculations.' => ['sales', 'Kalkulator Trading'],
            'quotations.' => ['sales', 'Quotation'],
            'customer_pos.' => ['sales', 'PO Customer'],
            'delivery_notes.' => ['sales', 'Surat Jalan'],
            'service_completions.' => ['sales', 'Penyelesaian Jasa'],
            'customer_invoices.' => ['sales', 'Invoice Customer'],
            'suppliers.' => ['purchasing', 'Supplier & Vendor'],
            'vendor_quotations.' => ['purchasing', 'Quotation Vendor'],
            'purchasing.approved_purchase_requests.' => ['purchasing', 'Purchase Request Disetujui'],
            'vendor_purchase_orders.' => ['purchasing', 'Purchase Order'],
            'goods_receipts.' => ['purchasing', 'Penerimaan Barang'],
            'purchasing.vendor_invoices.' => ['purchasing', 'Invoice Vendor'],
            'purchase_requests.' => ['accounting', 'Purchase Request'],
            'payment_requests.' => ['accounting', 'Payment Request'],
            'accounting_accounts.' => ['accounting', 'Rekening'],
            'vendor_invoices.' => ['accounting', 'Invoice Vendor'],
            'reconciliation.' => ['accounting', 'Rekonsiliasi'],
            'employees.' => ['hr_ga', 'Karyawan'],
            'attendance.' => ['hr_ga', 'Presensi'],
            'leave.' => ['hr_ga', 'Cuti'],
            'employee_trainings.' => ['hr_ga', 'Training'],
            'medical_records.' => ['hr_ga', 'Medical'],
            'company_assets.' => ['hr_ga', 'Barang & Aset'],
            'internal_audits.' => ['qms', 'Internal Audit'],
            'problem_records.' => ['qms', 'Problem Record'],
            'fleet_units.' => ['operational', 'Fleet / Unit'],
            'operational_schedules.' => ['operational', 'Schedule / Job List'],
            'operational_delivery_notes.' => ['operational', 'Surat Jalan Customer'],
            'operational_reconciliations.' => ['operational', 'Rekonsiliasi'],
            'operational_monitoring.' => ['operational', 'Monitoring Operasional'],
        ];

        foreach ($starts as $prefix => $location) {
            if (str_starts_with($slug, $prefix)) {
                return $location;
            }
        }

        return ['other', 'Fitur Lainnya'];
    }

    private function actionLabel(string $slug, string $fallback): string
    {
        $action = Str::afterLast($slug, '.');

        return [
            'view' => 'Lihat', 'create' => 'Tambah', 'update' => 'Ubah',
            'delete' => 'Hapus', 'submit' => 'Ajukan', 'review' => 'Review',
            'approve' => 'Setujui', 'reject' => 'Tolak', 'release' => 'Terbitkan',
            'print' => 'Cetak', 'export' => 'Ekspor', 'assign_department' => 'Tetapkan Department',
            'cross_department' => 'Lintas Department', 'deactivate' => 'Nonaktifkan',
            'reactivate' => 'Aktifkan kembali', 'access' => 'Akses',
        ][$action] ?? $fallback;
    }
}

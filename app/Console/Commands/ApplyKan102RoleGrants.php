<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ApplyKan102RoleGrants extends Command
{
    protected $signature = 'rbac:kan102-grants {--apply : Apply the exact approved KAN-102 delta (default is dry-run)}';

    protected $description = 'Preview or apply the approved KAN-102 grant delta without syncing role permissions';

    /** @var array<string, list<string>> */
    private const ADDITIONS = [
        'super_admin' => [
            'qms.access',
            'internal_audits.view',
            'problem_records.view',
        ],
        'admin' => [
            'purchase_requests.review',
            'purchase_requests.approve',
            'purchase_requests.reject',
            'problem_records.change_status',
            'customer_invoices.accounting_view',
            'customer_invoices.operational_reconciliation_reference',
            'quotations.release',
            'company_assets.assign',
            'vendor_invoices.payment_request_reference',
        ],
        'user' => [
            'employees.view',
            'hr_ga.access',
        ],
    ];

    /** @var array<string, list<string>> */
    private const REVOKES = [
        'super_admin' => [
            'internal_audits.create',
            'internal_audits.update',
            'internal_audits.change_status',
            'internal_audits.cross_department',
            'problem_records.create',
            'problem_records.update',
            'problem_records.change_status',
            'problem_records.cross_department',
        ],
    ];

    public function handle(): int
    {
        $identity = DB::selectOne('select current_database() as database_name, current_user as database_user');
        $this->line('Target: '.DB::connection()->getDriverName().' database='.$identity->database_name.' user='.$identity->database_user);
        $this->line($this->option('apply') ? 'Mode: apply approved grant delta' : 'Mode: dry-run (no database writes)');

        try {
            $result = $this->inspectDelta();
        } catch (Throwable $exception) {
            $this->error('Could not inspect grants ('.class_basename($exception).').');

            return self::FAILURE;
        }

        if ($this->reportMissingDefinitions($result)) {
            return self::FAILURE;
        }

        $this->reportPlan($result);
        if (! $this->option('apply')) {
            $this->info('Dry-run complete; no database changes made.');

            return self::SUCCESS;
        }

        $addCount = array_sum(array_map('count', $result['missing']));
        $revokeCount = array_sum(array_map('count', $result['to_revoke']));
        if ($addCount + $revokeCount === 0) {
            $this->info('All approved additions and revocations are already reconciled; no database changes made.');

            return self::SUCCESS;
        }

        if (! $this->confirm("Apply {$addCount} addition(s) and {$revokeCount} revocation(s) to database {$identity->database_name}?", false)) {
            $this->warn('Cancelled; no database changes made.');

            return self::SUCCESS;
        }

        try {
            $result = DB::transaction(fn (): array => $this->applyApprovedDelta($result));
        } catch (Throwable $exception) {
            $this->error('Grant update failed and the transaction was rolled back ('.class_basename($exception).').');

            return self::FAILURE;
        }

        if ($this->reportMissingDefinitions($result)) {
            return self::FAILURE;
        }

        $this->info("Applied {$result['added_count']} addition(s) and {$result['revoked_count']} revocation(s); unrelated grants were preserved.");
        foreach ($result['counts_after'] as $roleSlug => $count) {
            $this->line("Verified {$roleSlug} grant count after: {$count}");
        }

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $result */
    private function reportMissingDefinitions(array $result): bool
    {
        if ($result['missing_roles'] !== [] || $result['missing_permissions'] !== []) {
            foreach ($result['missing_roles'] as $slug) {
                $this->error("Missing role: {$slug}");
            }
            foreach ($result['missing_permissions'] as $slug) {
                $this->error("Missing permission: {$slug}");
            }

            return true;
        }

        return false;
    }

    /** @param array<string, mixed> $result */
    private function reportPlan(array $result): void
    {
        foreach ($this->roleSlugs() as $roleSlug) {
            $before = $result['counts_before'][$roleSlug];
            $present = $result['present'][$roleSlug] ?? [];
            $missing = $result['missing'][$roleSlug] ?? [];
            $toRevoke = $result['to_revoke'][$roleSlug] ?? [];
            $alreadyAbsent = $result['already_absent'][$roleSlug] ?? [];
            $this->newLine();
            $this->info("Role {$roleSlug}: {$before} grants before");
            $this->line('Already present: '.($present === [] ? '(none)' : implode(', ', $present)));
            $this->line('To add: '.($missing === [] ? '(none)' : implode(', ', $missing)));
            $this->line('To revoke: '.($toRevoke === [] ? '(none)' : implode(', ', $toRevoke)));
            if ($alreadyAbsent !== []) {
                $this->line('Already absent (no-op): '.implode(', ', $alreadyAbsent));
            }
            $this->line('Expected total after: '.($before + count($missing) - count($toRevoke)));
        }
    }

    /**
     * @return array{
     *   missing_roles: list<string>, missing_permissions: list<string>,
     *   counts_before: array<string, int>, present: array<string, list<string>>,
     *   missing: array<string, list<string>>, to_revoke: array<string, list<string>>,
     *   already_absent: array<string, list<string>>, added_count: int,
     *   revoked_count: int, counts_after: array<string, int>
     * }
     */
    private function inspectDelta(): array
    {
        $roleSlugs = $this->roleSlugs();
        $permissionSlugs = array_values(array_unique([
            ...array_merge(...array_values(self::ADDITIONS)),
            ...array_merge(...array_values(self::REVOKES)),
        ]));
        $roles = Role::query()->whereIn('slug', $roleSlugs)->get()->keyBy('slug');
        $permissions = Permission::query()->whereIn('slug', $permissionSlugs)->get()->keyBy('slug');
        $missingRoles = array_values(array_diff($roleSlugs, $roles->keys()->all()));
        $missingPermissions = array_values(array_diff($permissionSlugs, $permissions->keys()->all()));
        $countsBefore = [];
        $present = [];
        $missing = [];
        $toRevoke = [];
        $alreadyAbsent = [];

        foreach ($roleSlugs as $roleSlug) {
            $role = $roles->get($roleSlug);
            $countsBefore[$roleSlug] = $role ? $role->permissions()->count() : 0;
            $granted = $role ? $role->permissions()->pluck('permissions.slug')->all() : [];
            $additionSlugs = self::ADDITIONS[$roleSlug] ?? [];
            $revokeSlugs = self::REVOKES[$roleSlug] ?? [];
            $present[$roleSlug] = array_values(array_intersect($additionSlugs, $granted));
            $missing[$roleSlug] = array_values(array_diff($additionSlugs, $granted));
            $toRevoke[$roleSlug] = array_values(array_intersect($revokeSlugs, $granted));
            $alreadyAbsent[$roleSlug] = array_values(array_diff($revokeSlugs, $granted));
        }

        return [
            'missing_roles' => $missingRoles,
            'missing_permissions' => $missingPermissions,
            'counts_before' => $countsBefore,
            'present' => $present,
            'missing' => $missing,
            'to_revoke' => $toRevoke,
            'already_absent' => $alreadyAbsent,
            'added_count' => 0,
            'revoked_count' => 0,
            'counts_after' => $countsBefore,
        ];
    }

    /**
     * @param  array<string, mixed>  $expected
     * @return array{
     *   missing_roles: list<string>, missing_permissions: list<string>,
     *   counts_before: array<string, int>, present: array<string, list<string>>,
     *   missing: array<string, list<string>>, to_revoke: array<string, list<string>>,
     *   already_absent: array<string, list<string>>, added_count: int,
     *   revoked_count: int, counts_after: array<string, int>
     * }
     */
    private function applyApprovedDelta(array $expected): array
    {
        Role::query()->whereIn('slug', $this->roleSlugs())->orderBy('id')->lockForUpdate()->get();
        $result = $this->inspectDelta();
        if ($result['missing_roles'] !== [] || $result['missing_permissions'] !== []) {
            return $result;
        }
        if ($result['counts_before'] !== $expected['counts_before']
            || $result['missing'] !== $expected['missing']
            || $result['to_revoke'] !== $expected['to_revoke']) {
            throw new \RuntimeException('The grant delta changed after dry-run confirmation.');
        }

        $revoked = 0;
        foreach (array_keys(self::REVOKES) as $roleSlug) {
            $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
            $permissionIds = Permission::query()->whereIn('slug', $result['to_revoke'][$roleSlug])->pluck('id')->all();
            if ($permissionIds === []) {
                continue;
            }

            $revoked += DB::table('permission_role')
                ->where('role_id', $role->id)
                ->whereIn('permission_id', $permissionIds)
                ->delete();
        }

        $added = 0;
        foreach (array_keys(self::ADDITIONS) as $roleSlug) {
            $slugs = self::ADDITIONS[$roleSlug];
            $role = Role::query()->where('slug', $roleSlug)->firstOrFail();
            $permissionIds = Permission::query()->whereIn('slug', $result['missing'][$roleSlug])->pluck('id')->all();
            if ($permissionIds === []) {
                continue;
            }

            $now = now();
            $rows = array_map(fn (int $permissionId): array => [
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ], $permissionIds);
            $added += DB::table('permission_role')->insertOrIgnore($rows);
        }

        $verified = $this->inspectDelta();
        if (array_filter($verified['missing']) !== []
            || array_filter($verified['to_revoke']) !== []
            || $added !== array_sum(array_map('count', $result['missing']))
            || $revoked !== array_sum(array_map('count', $result['to_revoke']))) {
            throw new \RuntimeException('Post-update verification did not match the approved grant delta.');
        }

        $verified['present'] = $result['present'];
        $verified['missing'] = $result['missing'];
        $verified['to_revoke'] = $result['to_revoke'];
        $verified['already_absent'] = $result['already_absent'];
        $verified['added_count'] = $added;
        $verified['revoked_count'] = $revoked;
        $verified['counts_after'] = $verified['counts_before'];
        $verified['counts_before'] = $result['counts_before'];

        return $verified;
    }

    /** @return list<string> */
    private function roleSlugs(): array
    {
        return array_values(array_unique([...array_keys(self::ADDITIONS), ...array_keys(self::REVOKES)]));
    }
}

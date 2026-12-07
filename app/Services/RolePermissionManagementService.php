<?php

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RolePermissionManagementService
{
    public function __construct(
        private readonly PermissionCatalogService $catalog,
        private readonly AuditLogService $auditLog,
    ) {}

    /** @param list<string> $permissionSlugs */
    public function update(Role $role, int $expectedVersion, array $permissionSlugs, User $actor, Request $request): bool
    {
        return DB::transaction(function () use ($role, $expectedVersion, $permissionSlugs, $actor, $request): bool {
            $lockedRole = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();
            if ($lockedRole->permission_version !== $expectedVersion) {
                throw ValidationException::withMessages(['permission_version' => 'Permission role ini sudah berubah. Muat ulang sebelum menyimpan.']);
            }

            $permissionSlugs = array_values(array_unique($permissionSlugs));
            sort($permissionSlugs);
            $this->catalog->validateForRole($lockedRole, $permissionSlugs);

            $oldSlugs = $lockedRole->permissions()->orderBy('slug')->pluck('slug')->all();
            sort($oldSlugs);
            $added = array_values(array_diff($permissionSlugs, $oldSlugs));
            $removed = array_values(array_diff($oldSlugs, $permissionSlugs));

            if ($added === [] && $removed === []) {
                return false;
            }

            $permissionIds = DB::table('permissions')->whereIn('slug', $permissionSlugs)->pluck('id')->all();
            $lockedRole->permissions()->sync($permissionIds);
            $lockedRole->forceFill(['permission_version' => $lockedRole->permission_version + 1])->save();

            $affectedUserIds = DB::table('role_user')->where('role_id', $lockedRole->id)->pluck('user_id')->all();
            if ($affectedUserIds !== []) {
                User::query()->whereIn('id', $affectedUserIds)->increment('session_version');
            }

            $this->auditLog->recordRolePermissionChange(
                role: $lockedRole,
                actor: $actor,
                added: $added,
                removed: $removed,
                affectedUsers: count($affectedUserIds),
                request: $request,
            );

            return true;
        }, attempts: 3);
    }
}

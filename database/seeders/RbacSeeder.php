<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RbacSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            $roleDefinitions = config('rbac.business_roles', []);
            $permissionDefinitions = config('permissions', []);
            $roleSlugs = ['super_admin', 'admin', 'user'];
            $roles = [];

            foreach ($roleSlugs as $slug) {
                $definition = $roleDefinitions[$slug] ?? null;
                if (! is_array($definition) || ! is_string($definition['name'] ?? null) || ! is_string($definition['description'] ?? null)) {
                    throw new \LogicException("RBAC role configuration is invalid for {$slug}.");
                }

                $role = Role::firstOrCreate(
                    ['slug' => $slug],
                    ['name' => $definition['name'], 'description' => $definition['description']],
                );
                if ($slug === 'super_admin') {
                    $role->forceFill(['is_system' => true])->save();
                }

                $roles[$slug] = $role;
            }

            Permission::firstOrCreate(
                ['slug' => 'dashboard.view_department'],
                [
                    'name' => 'Lihat dashboard departemen',
                    'module' => 'dashboard',
                    'description' => 'Melihat pekerjaan dalam departemen sendiri',
                ],
            );

            $permissionIdsBySlug = [];
            foreach ($permissionDefinitions as $definition) {
                if (! is_array($definition)
                    || ! is_string($definition['slug'] ?? null)
                    || ! is_string($definition['name'] ?? null)
                    || ! is_string($definition['module'] ?? null)
                    || ! is_string($definition['description'] ?? null)) {
                    throw new \LogicException('RBAC permission configuration contains an invalid entry.');
                }

                $permission = Permission::updateOrCreate(['slug' => $definition['slug']], $definition);
                $permissionIdsBySlug[$definition['slug']] = $permission->id;
            }

            foreach ($roleSlugs as $slug) {
                $role = $roles[$slug];
                if (! $role->wasRecentlyCreated) {
                    continue;
                }

                $grantSlugs = config("rbac.default_role_permissions.{$slug}", null);
                if (! is_array($grantSlugs)) {
                    throw new \LogicException("RBAC default grants are missing for {$slug}.");
                }

                $grantIds = [];
                foreach ($grantSlugs as $grantSlug) {
                    if (! is_string($grantSlug) || ! isset($permissionIdsBySlug[$grantSlug])) {
                        throw new \LogicException("RBAC default grants contain an unknown permission for {$slug}.");
                    }
                    $grantIds[] = $permissionIdsBySlug[$grantSlug];
                }

                $role->permissions()->syncWithoutDetaching(array_values(array_unique($grantIds)));
            }

            foreach (config('rbac.existing_role_additive_permissions', []) as $slug => $grantSlugs) {
                $role = $roles[$slug] ?? null;
                if (! $role instanceof Role || ! is_array($grantSlugs)) {
                    throw new \LogicException("RBAC additive grants are invalid for {$slug}.");
                }

                $grantIds = [];
                foreach ($grantSlugs as $grantSlug) {
                    if (! is_string($grantSlug) || ! isset($permissionIdsBySlug[$grantSlug])) {
                        throw new \LogicException("RBAC additive grants contain an unknown permission for {$slug}.");
                    }
                    $grantIds[] = $permissionIdsBySlug[$grantSlug];
                }

                $role->permissions()->syncWithoutDetaching(array_values(array_unique($grantIds)));
            }
        });
    }
}

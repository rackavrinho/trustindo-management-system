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
        DB::transaction(function () {
            $role = Role::firstOrCreate(
                ['slug' => 'super_admin'],
                [
                    'name' => 'Super Admin',
                    'description' => 'Administrator utama sistem TRUSTINDO AI',
                ]
            );

            $role->forceFill([
                'is_system' => true,
            ])->save();

            $permissions = [
                [
                    'name' => 'View Users',
                    'slug' => 'users.view',
                    'module' => 'users',
                    'description' => 'Melihat daftar pengguna',
                ],
                [
                    'name' => 'Create Users',
                    'slug' => 'users.create',
                    'module' => 'users',
                    'description' => 'Membuat akun pengguna',
                ],
                [
                    'name' => 'Update Users',
                    'slug' => 'users.update',
                    'module' => 'users',
                    'description' => 'Memperbarui data pengguna',
                ],
                [
                    'name' => 'Deactivate Users',
                    'slug' => 'users.deactivate',
                    'module' => 'users',
                    'description' => 'Menonaktifkan akun pengguna',
                ],
                [
                    'name' => 'Assign Roles',
                    'slug' => 'roles.assign',
                    'module' => 'roles',
                    'description' => 'Mengatur role pengguna',
                ],
                [
                    'name' => 'Reactivate Users',
                    'slug' => 'users.reactivate',
                    'module' => 'users',
                    'description' => 'Mengaktifkan kembali akun karyawan',
                ],
                [
                    'name' => 'View Audit Logs',
                    'slug' => 'audit_logs.view',
                    'module' => 'audit_logs',
                    'description' => 'Melihat riwayat aktivitas administratif sistem',
                ],
                [
                    'name' => 'View System Settings',
                    'slug' => 'settings.view',
                    'module' => 'settings',
                    'description' => 'Melihat konfigurasi sistem',
                ],
                [
                    'name' => 'Update System Settings',
                    'slug' => 'settings.update',
                    'module' => 'settings',
                    'description' => 'Memperbarui konfigurasi sistem',
                ],
            ];

            $permissionIds = [];

            foreach ($permissions as $data) {
                $permission = Permission::updateOrCreate(
                    ['slug' => $data['slug']],
                    $data
                );

                $permissionIds[] = $permission->id;
            }

            $role->permissions()->syncWithoutDetaching($permissionIds);
        });
    }
}

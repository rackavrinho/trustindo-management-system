<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);

        $permission = Permission::firstOrCreate(
            ['slug' => 'dashboard.view_department'],
            [
                'name' => 'Lihat dashboard departemen',
                'module' => 'dashboard',
                'description' => 'Melihat pekerjaan dalam departemen sendiri',
            ]
        );
        $pic = Role::firstOrCreate(
            ['slug' => 'pic'],
            ['name' => 'PIC Bidang', 'is_system' => false]
        );
        $pic->permissions()->syncWithoutDetaching([$permission->id]);

        $departments = [
            'SALES' => 'Sales & Marketing',
            'PURCHASING' => 'Purchasing',
            'OPS' => 'Operasional',
            'HRGA' => 'HR & GA',
            'ACC' => 'Accounting',
            'QMS' => 'QMS',
        ];

        foreach ($departments as $code => $name) {
            Department::firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'is_active' => true,
                ]
            );
        }
    }
}

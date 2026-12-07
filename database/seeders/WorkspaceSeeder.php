<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Role;
use App\Services\PositionNameNormalizer;
use Illuminate\Database\Seeder;

class WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);
        $permission = Permission::firstOrCreate(['slug' => 'dashboard.view_department'], ['name' => 'Lihat dashboard departemen', 'module' => 'dashboard', 'description' => 'Melihat pekerjaan dalam departemen sendiri']);
        $pic = Role::firstOrCreate(['slug' => 'pic'], ['name' => 'PIC Bidang', 'is_system' => false]);
        $pic->permissions()->syncWithoutDetaching([$permission->id]);
        Role::firstOrCreate(['slug' => 'user'], ['name' => 'Pengguna Bidang', 'is_system' => false]);
        $positionNames = app(PositionNameNormalizer::class);
        foreach (['SALES' => 'Sales & Marketing', 'PURCHASING' => 'Purchasing', 'OPS' => 'Operasional', 'HRGA' => 'HR & GA', 'ACC' => 'Accounting', 'QMS' => 'QMS'] as $code => $name) {
            $department = Department::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            foreach (['PIC' => 'PIC Bidang', 'STAFF' => 'Staf Bidang'] as $suffix => $position) {
                Position::firstOrCreate(['code' => $code.'_'.$suffix], ['department_id' => $department->id, 'name' => $position, 'normalized_name' => $positionNames->normalize($position), 'is_active' => true]);
            }
        }
    }
}

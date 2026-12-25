<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

class WorkspaceSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RbacSeeder::class);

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

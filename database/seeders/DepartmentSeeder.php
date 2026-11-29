<?php

namespace Database\Seeders;

use App\Modules\Departments\Models\Department;
use Illuminate\Database\Seeder;

class DepartmentSeeder extends Seeder
{
    public function run(): void
    {
        $departments = [
            ['code' => 'TRIAGE', 'name' => 'Triagem', 'is_triage' => true],
            ['code' => 'COMPLAINTS', 'name' => 'Reclamações', 'is_triage' => false],
            ['code' => 'SERVICES', 'name' => 'Serviços', 'is_triage' => false],
            ['code' => 'TECHNICAL_SUPPORT', 'name' => 'Suporte técnico', 'is_triage' => false],
            ['code' => 'FINANCIAL', 'name' => 'Financeiro', 'is_triage' => false],
        ];

        foreach ($departments as $department) {
            Department::updateOrCreate(
                ['code' => $department['code']],
                $department
            );
        }
    }
}

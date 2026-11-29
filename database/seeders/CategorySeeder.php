<?php

namespace Database\Seeders;

use App\Modules\Departments\Models\Department;
use App\Modules\Tickets\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['code' => 'COMPLAINT', 'name' => 'Reclamação', 'department' => 'COMPLAINTS'],
            ['code' => 'REFUND', 'name' => 'Reembolso', 'department' => 'FINANCIAL'],
            ['code' => 'BILLING', 'name' => 'Cobrança', 'department' => 'FINANCIAL'],
            ['code' => 'SERVICE', 'name' => 'Serviço', 'department' => 'SERVICES'],
            ['code' => 'TECHNICAL_SUPPORT', 'name' => 'Suporte técnico', 'department' => 'TECHNICAL_SUPPORT'],
        ];

        foreach ($categories as $category) {
            $department = Department::where('code', $category['department'])->firstOrFail();

            Category::updateOrCreate(
                ['code' => $category['code']],
                [
                    'name' => $category['name'],
                    'department_id' => $department->id,
                ]
            );
        }
    }
}

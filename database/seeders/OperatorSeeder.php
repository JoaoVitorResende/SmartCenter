<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Departments\Models\Department;
use App\Modules\Operators\Enums\OperatorRole;
use App\Modules\Operators\Models\Operator;
use App\Modules\Users\Enums\UserRole;
use Illuminate\Database\Seeder;

class OperatorSeeder extends Seeder
{
    public function run(): void
    {
        // Ajuste o nome se o seu departamento tiver outro (ex.: "Financial")
        $department = Department::where('name', 'Financeiro')->first();

        if ($department === null) {
            $this->command?->error('Departamento "Financeiro" não encontrado.');

            return;
        }

        $user = User::firstOrCreate(
            ['email' => 'operador.financeiro@smartcenter.test'],
            [
                'name' => 'Operador Financeiro',
                'password' => 'password123', // o cast "hashed" gera o hash
            ],
        );

        // "role" não está no $fillable, então é atribuído direto
        $user->role = UserRole::Operator;
        $user->save();

        Operator::firstOrCreate(
            ['user_id' => $user->id],
            [
                'department_id' => $department->id,
                // Usa o primeiro caso do enum; troque pelo que fizer sentido
                'role' => OperatorRole::cases()[0],
            ],
        );

        $this->command?->info('Operador criado: operador.financeiro@smartcenter.test / password123');
    }
}

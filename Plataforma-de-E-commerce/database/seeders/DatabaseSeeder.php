<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(CatalogSeeder::class);

        // Em produção, as contas de demonstração só são criadas com DEMO_PASSWORD definida.
        $password = app()->isProduction() ? config('app.demo_password') : 'password';

        if (filled($password)) {
            $this->seedUser('Admin', 'admin@loja.test', UserRole::Admin, $password);
            $this->seedUser('Cliente', 'cliente@loja.test', UserRole::Customer, $password);
        }

        // Encomendas de exemplo só fora de produção
        if (! app()->isProduction()) {
            $this->call(OrderSeeder::class);
        }
    }

    private function seedUser(string $name, string $email, UserRole $role, string $password): User
    {
        return User::unguarded(fn (): User => User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => $password, 'role' => $role, 'email_verified_at' => now()],
        ));
    }
}
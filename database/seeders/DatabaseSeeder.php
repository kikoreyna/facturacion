<?php

namespace Database\Seeders;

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
        // User::factory(10)->create();

        $admin = User::updateOrCreate(
            ['email' => 'admin@xisatech.com'],
            ['name' => 'Administrador', 'password' => 'admin12345'],
        );
        $admin->forceFill(['is_admin' => true])->save();

        $this->call(TariffSeeder::class);
    }
}

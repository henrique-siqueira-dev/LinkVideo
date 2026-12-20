<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $masterPassword = config('linkvideo.master_password');

        if (blank($masterPassword)) {
            throw new RuntimeException('Defina MASTER_PASSWORD no .env antes de rodar o seeder.');
        }

        foreach (config('linkvideo.masters') as $master) {
            $this->ensureMaster($master, $masterPassword);
        }

        $adminPassword = config('linkvideo.admin_password');

        if (blank($adminPassword)) {
            $this->command?->warn('ADMIN_PASSWORD vazia: o administrador não foi criado.');

            return;
        }

        $this->ensureMaster(config('linkvideo.admin'), $adminPassword);
    }

    private function ensureMaster(array $account, string $initialPassword): void
    {
        $user = User::firstOrNew(['email' => $account['email']]);

        if (! $user->exists) {
            $user->password = $initialPassword;
            $user->email_verified_at = now();
        }

        $user->name = $user->name ?: $account['name'];
        $user->role = UserRole::Master;
        $user->save();
    }
}

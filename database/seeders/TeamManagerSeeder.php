<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class TeamManagerSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->managerAccounts() as $index => $account) {
            $password = Str::password(32);
            $manager = User::firstOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => Hash::make($password),
                    'email_verified_at' => now(),
                    'role' => User::ROLE_TEAM_MANAGER,
                ],
            );

            if ($manager->wasRecentlyCreated) {
                $this->command?->info(sprintf(
                    'Team manager %d: %s | generated password: %s',
                    $index + 1,
                    $account['email'],
                    $password,
                ));
            }
        }
    }

    /**
     * @return list<array{name: string, email: string}>
     */
    private function managerAccounts(): array
    {
        return collect(range(1, 8))
            ->map(fn (int $number): array => [
                'name' => 'Team Manager '.$number,
                'email' => $number === 1 ? 'user@gmail.com' : "manager{$number}@kickhub.local",
            ])
            ->all();
    }
}

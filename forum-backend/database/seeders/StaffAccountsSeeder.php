<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class StaffAccountsSeeder extends Seeder
{
    private const ACCOUNT_NAMES = [
        'cpdo' => 'CPDO Planner',
        'reviewer' => 'Technical Reviewer',
        'legislative' => 'Legislative Reviewer',
    ];

    public function run(): void
    {
        $accounts = $this->validatedAccounts();

        DB::transaction(function () use ($accounts): void {
            foreach ($accounts as $account) {
                $existingUser = User::query()->where('email', $account['email'])->first();

                if ($existingUser !== null) {
                    if ($existingUser->role !== $account['role']) {
                        throw new RuntimeException(
                            "Email {$account['email']} is already assigned to a different role.",
                        );
                    }

                    continue;
                }

                $user = new User([
                    'name' => self::ACCOUNT_NAMES[$account['role']],
                    'email' => $account['email'],
                    'password' => $account['password'],
                ]);
                $user->forceFill(['role' => $account['role']])->save();
            }
        });
    }

    private function validatedAccounts(): array
    {
        $configuredAccounts = config('staff_accounts.accounts', []);
        $accounts = [];

        foreach (self::ACCOUNT_NAMES as $role => $name) {
            $email = trim((string) ($configuredAccounts[$role]['email'] ?? ''));
            $password = (string) ($configuredAccounts[$role]['password'] ?? '');
            $environmentRole = strtoupper($role);

            if ($email === '' || $password === '') {
                throw new RuntimeException(
                    "Set FORUM_SEED_{$environmentRole}_EMAIL and FORUM_SEED_{$environmentRole}_PASSWORD in .env before seeding staff accounts.",
                );
            }

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException("FORUM_SEED_{$environmentRole}_EMAIL must be a valid email address.");
            }

            if (mb_strlen($password) < 9) {
                throw new RuntimeException("FORUM_SEED_{$environmentRole}_PASSWORD must be at least 12 characters.");
            }

            $accounts[] = [
                'role' => $role,
                'email' => mb_strtolower($email),
                'password' => $password,
            ];
        }

        $emails = array_column($accounts, 'email');
        if (count(array_unique($emails)) !== count($emails)) {
            throw new RuntimeException('Each staff role must use a distinct email address.');
        }

        return $accounts;
    }
}

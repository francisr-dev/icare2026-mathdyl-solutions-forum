<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\StaffAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class StaffAccountsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_staff_roles_idempotently_with_hashed_passwords(): void
    {
        config([
            'staff_accounts.accounts' => [
                'cpdo' => ['email' => 'planner@example.test', 'password' => 'planner-secret-123'],
                'reviewer' => ['email' => 'reviewer@example.test', 'password' => 'reviewer-secret-123'],
                'legislative' => ['email' => 'council@example.test', 'password' => 'council-secret-123'],
            ],
        ]);

        $this->seed(StaffAccountsSeeder::class);
        $this->seed(StaffAccountsSeeder::class);

        $this->assertDatabaseCount('users', 3);
        foreach ([
            ['planner@example.test', 'cpdo', 'planner-secret-123'],
            ['reviewer@example.test', 'reviewer', 'reviewer-secret-123'],
            ['council@example.test', 'legislative', 'council-secret-123'],
        ] as [$email, $role, $password]) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->assertSame($role, $user->role);
            $this->assertTrue(Hash::check($password, $user->password));
        }
    }

    public function test_it_requires_credentials_for_every_staff_role(): void
    {
        config(['staff_accounts.accounts' => []]);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set FORUM_SEED_CPDO_EMAIL');

        $this->seed(StaffAccountsSeeder::class);
    }
}

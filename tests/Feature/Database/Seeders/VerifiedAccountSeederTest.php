<?php

namespace Tests\Feature\Database\Seeders;

use App\Models\User;
use Database\Seeders\VerifiedAccountSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class VerifiedAccountSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_creates_a_verified_account_with_the_configured_password(): void
    {
        config([
            'seed_account.name' => 'shoaib',
            'seed_account.email' => 'shoaibivs@gmail.com',
            'seed_account.password' => 'test-password',
        ]);
        $this->travelTo('2026-12-07 10:00:00');

        $this->seed(VerifiedAccountSeeder::class);

        $user = User::query()->where('email', 'shoaibivs@gmail.com')->firstOrFail();

        $this->assertSame('shoaib', $user->name);
        $this->assertSame('2026-12-07 10:00:00', $user->email_verified_at->toDateTimeString());
        $this->assertTrue(Hash::check('test-password', $user->password));
    }

    public function test_verifies_an_existing_account_without_replacing_its_password(): void
    {
        config([
            'seed_account.name' => 'shoaib',
            'seed_account.email' => 'shoaibivs@gmail.com',
            'seed_account.password' => null,
        ]);
        $this->travelTo('2026-12-07 10:00:00');
        $user = User::factory()->unverified()->create([
            'name' => 'Old Name',
            'email' => 'shoaibivs@gmail.com',
            'password' => 'existing-password',
        ]);

        $this->seed(VerifiedAccountSeeder::class);
        $this->seed(VerifiedAccountSeeder::class);

        $user->refresh();

        $this->assertSame('shoaib', $user->name);
        $this->assertSame('2026-12-07 10:00:00', $user->email_verified_at->toDateTimeString());
        $this->assertTrue(Hash::check('existing-password', $user->password));
        $this->assertDatabaseCount('users', 1);
    }
}

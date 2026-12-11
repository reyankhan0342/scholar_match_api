<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class VerifiedAccountSeeder extends Seeder
{
    /**
     * Create or verify the configured account without changing an existing password.
     */
    public function run(): void
    {
        $name = config('seed_account.name');
        $email = config('seed_account.email');

        if (! is_string($name) || trim($name) === '' || ! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Set a valid SEED_ACCOUNT_NAME and SEED_ACCOUNT_EMAIL before running this seeder.');
        }

        $email = mb_strtolower(trim($email));
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $password = config('seed_account.password');

            if (! is_string($password) || mb_strlen($password) < 8) {
                throw new RuntimeException('Set SEED_ACCOUNT_PASSWORD (at least 8 characters) before creating the account.');
            }

            $user->password = $password;
        }

        $user->name = trim($name);
        $user->email_verified_at = now();
        $user->save();
    }
}

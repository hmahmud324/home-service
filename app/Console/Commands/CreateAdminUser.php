<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** Admins are never created through public registration (spec 4.1). */
class CreateAdminUser extends Command
{
    protected $signature = 'marketplace:create-admin {email : Email address of the new admin} {--name= : Display name}';

    protected $description = 'Create an administrator account (prompts for the password).';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = $this->option('name') ?: $this->ask('Name');
        $password = $this->secret('Password (input hidden)');
        $confirm = $this->secret('Confirm password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => ['required', 'confirmed', Password::min(12)],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User;
        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => UserRole::Admin->value,
            'email_verified_at' => now(),
        ])->save();

        $this->info("Admin {$email} created.");

        return self::SUCCESS;
    }
}

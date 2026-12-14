<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

/**
 * Admins are never created through public registration (spec 4.1).
 *
 * --password makes the command non-interactive, so it also works from a
 * deployment shell or one-off job (e.g. Render) where no prompt is available.
 * --promote grants admin to an existing account instead of failing on the
 * unique email, which covers "I registered as a customer first".
 */
class CreateAdminUser extends Command
{
    protected $signature = 'marketplace:create-admin
        {email : Email address of the admin}
        {--name= : Display name}
        {--password= : Password (min 12 characters); skips the interactive prompts}
        {--promote : Grant admin to the existing account with this email instead of failing}';

    protected $description = 'Create an administrator account, or promote an existing account with --promote.';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $promote = (bool) $this->option('promote');

        if ($existing && ! $promote) {
            $this->error("A user with {$email} already exists. Re-run with --promote to grant administrator access.");

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?? '');
        // An explicit password means automation: never prompt, even if stdin looks interactive.
        $passwordSupplied = $password !== '';

        $name = (string) ($this->option('name') ?? '');

        // Keep an existing display name; automated runs get a safe default.
        if ($name === '' && $existing !== null) {
            $name = $existing->name;
        }

        if ($name === '' && ! $passwordSupplied && $this->input->isInteractive()) {
            $name = (string) $this->ask('Name');
        }

        if ($name === '') {
            $name = 'Administrator';
        }

        $confirm = $password;

        // Only prompt when a human is actually there. Deployment shells and
        // one-off jobs run without a TTY: they must pass --password instead.
        if ($password === '' && $this->input->isInteractive()) {
            $password = (string) $this->secret(
                $existing ? 'New password (leave empty to keep the current one)' : 'Password (input hidden)'
            );

            $confirm = $password !== '' ? (string) $this->secret('Confirm password') : '';
        }

        $isNew = $existing === null;
        $changesPassword = $password !== '';

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
        ];

        if ($isNew || $changesPassword) {
            $rules['password'] = ['required', 'confirmed', Password::min(12)];
        }

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password, 'password_confirmation' => $confirm],
            $rules
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = $existing ?? new User;

        $user->forceFill([
            'name' => $name,
            'role' => UserRole::Admin->value,
            'is_active' => true,
            // Admins never sit in the verification queue.
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        if ($existing === null) {
            $user->email = $email;
        }

        if ($changesPassword) {
            $user->password = Hash::make($password);
        }

        $user->save();

        $this->info($existing ? "Existing account {$email} promoted to admin." : "Admin {$email} created.");

        return self::SUCCESS;
    }
}

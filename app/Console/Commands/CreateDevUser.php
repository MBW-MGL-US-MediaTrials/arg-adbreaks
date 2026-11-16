<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;

#[Signature('dev:user {email : The team member\'s email address, used as the sign-in name} {--name= : Display name (defaults to the part of the email before @)}')]
#[Description('Create a development-team sign-in for /dev, or reset its password')]
class CreateDevUser extends Command
{
    public function handle(): int
    {
        $email = Str::lower((string) $this->argument('email'));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error("\"{$email}\" is not a valid email address.");

            return self::FAILURE;
        }

        $password = password(
            label: 'Password',
            required: true,
            validate: fn (string $value): ?string => Str::length($value) < 12
                ? 'Use at least 12 characters.'
                : null,
            hint: 'At least 12 characters. It is never shown or logged.',
        );

        $user = User::query()->firstOrNew(['email' => $email]);
        $isNewUser = ! $user->exists;

        $user->fill([
            'name' => $this->option('name') ?? ($user->name ?? Str::before($email, '@')),
            'password' => $password,
        ])->save();

        $this->info($isNewUser
            ? "Created a /dev sign-in for {$email}."
            : "Updated the /dev sign-in for {$email}.");

        return self::SUCCESS;
    }
}

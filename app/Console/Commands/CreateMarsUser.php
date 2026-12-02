<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateMarsUser extends Command
{
    protected $signature = 'mars:user:create';

    protected $description = 'Interactively provision a MARS login account';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('This command requires interactive input.');

            return self::INVALID;
        }

        $name = trim((string) $this->ask('Name'));
        $email = Str::lower(trim((string) $this->ask('Email')));
        $identity = Validator::make(['name' => $name, 'email' => $email], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        if ($identity->fails()) {
            $this->error('Enter a name and a valid email (up to 255 characters each).');

            return self::INVALID;
        }

        $password = $this->secret('Password (at least 12 characters)', false);
        $confirmation = $this->secret('Confirm password', false);
        $secret = Validator::make(['password' => $password, 'password_confirmation' => $confirmation], [
            'password' => ['bail', 'required', 'string', 'min:12', 'regex:/\A[^\x00]{1,72}\z/', 'confirmed'],
        ]);

        if ($secret->fails()) {
            $this->error('Enter matching passwords of at least 12 characters and at most 72 bytes, without NUL bytes.');

            return self::INVALID;
        }

        try {
            User::query()->create(['name' => $name, 'email' => $email, 'password' => $password]);
        } catch (UniqueConstraintViolationException) {
            $this->error('An account with this email already exists.');

            return self::FAILURE;
        }

        $this->info('MARS user created.');

        return self::SUCCESS;
    }
}

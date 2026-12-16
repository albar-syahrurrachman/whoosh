<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CreateAdminAccount extends Command
{
    protected $signature = 'admin:create {--email= : Admin email address} {--name= : Admin display name}';

    protected $description = 'Create an admin account with an interactively entered password';

    public function handle(): int
    {
        $email = $this->option('email') ?: $this->ask('Email admin');
        $name = $this->option('name') ?: $this->ask('Nama admin');

        if (! is_string($email) || ! is_string($name)) {
            $this->error('Email dan nama wajib diisi.');

            return self::FAILURE;
        }

        $email = strtolower(trim($email));
        $validator = Validator::make(
            ['email' => $email, 'name' => $name],
            [
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
                'name' => ['required', 'string', 'max:255'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $password = $this->secret('Password admin (minimal 8 karakter)', false);
        $confirmation = $this->secret('Ulangi password admin', false);

        if (! is_string($password) || strlen($password) < 8) {
            $this->error('Password harus memiliki minimal 8 karakter.');

            return self::FAILURE;
        }

        if (! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $this->error('Konfirmasi password tidak cocok.');

            return self::FAILURE;
        }

        $user = new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = $password;
        $user->role = User::ROLE_ADMIN;
        $user->save();

        $this->info('Akun admin berhasil dibuat.');

        return self::SUCCESS;
    }
}

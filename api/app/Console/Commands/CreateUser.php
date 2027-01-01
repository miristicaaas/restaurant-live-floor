<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateUser extends Command
{
    protected $signature = 'app:create-user {email} {name} {role : manager, floor, atau kitchen}';

    protected $description = 'Membuat akun pengguna; kata sandi diketik tersembunyi';

    public function handle(): int
    {
        $data = [...$this->arguments(), 'password' => $this->secret('Kata sandi (minimal 10 karakter, huruf dan angka)')];
        $validator = Validator::make($data, [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => ['required', Password::min(10)->letters()->numbers()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        User::create($validator->validated());
        $this->info("Akun {$data['email']} dibuat.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create
                            {--name= : Admin name}
                            {--email= : Admin email}
                            {--password= : Admin password}';

    protected $description = 'Create an admin user';

    public function handle(): int
    {
        $name = $this->option('name') ?: text(
            label: 'Admin name',
            required: true
        );

        $email = $this->option('email') ?: text(
            label: 'Admin email',
            required: true
        );

        $plainPassword = $this->option('password') ?: password(
            label: 'Password (minimum 8 characters)',
            required: true
        );

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $plainPassword],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8'],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $plainPassword,   // hashed automatically by the model cast
            'role' => 'admin',
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        $this->info("Admin created: {$email}");

        return self::SUCCESS;
    }
}